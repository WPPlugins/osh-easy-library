<?php

/** Quality: revisionable tab content, efficient folder counts, and breadcrumb schema. */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/** WordPress 6.4+ saves/restores these fields together with normal post revisions. */
add_action( 'init', function () {
    if ( !function_exists( 'wp_post_revision_meta_keys' ) ) {
        return;
    }
    register_post_meta( 'elib_article', '_elib_tabs', array(
        'type'              => 'array',
        'single'            => true,
        'show_in_rest'      => false,
        'revisions_enabled' => true,
        'auth_callback'     => static function () {
            return current_user_can( 'edit_posts' );
        },
    ) );
    register_post_meta( 'elib_article', '_elib_summary', array(
        'type'              => 'string',
        'single'            => true,
        'show_in_rest'      => false,
        'revisions_enabled' => true,
        'auth_callback'     => static function () {
            return current_user_can( 'edit_posts' );
        },
    ) );
}, 15 );
/** Invalidate cached counts after changes that can affect folder membership or visibility. */
function elib_invalidate_folder_counts() {
    update_option( 'elib_folder_count_revision', wp_generate_uuid4(), false );
}

add_action(
    'save_post_elib_article',
    'elib_invalidate_folder_counts',
    99,
    0
);
add_action(
    'deleted_post',
    function ( $id, $post ) {
        if ( $post instanceof WP_Post && $post->post_type === 'elib_article' ) {
            elib_invalidate_folder_counts();
        }
    },
    10,
    2
);
add_action(
    'set_object_terms',
    function (
        $id,
        $terms,
        $tt_ids,
        $taxonomy
    ) {
        if ( $taxonomy === 'elib_folder' && get_post_type( $id ) === 'elib_article' ) {
            elib_invalidate_folder_counts();
        }
    },
    99,
    4
);
add_action(
    'deleted_term_relationships',
    function ( $id, $tt_ids, $taxonomy ) {
        if ( $taxonomy === 'elib_folder' && get_post_type( $id ) === 'elib_article' ) {
            elib_invalidate_folder_counts();
        }
    },
    99,
    3
);
foreach ( array(
    'created_elib_folder',
    'edited_elib_folder',
    'delete_elib_folder',
    'update_option_elib_libraries',
    'delete_option_elib_libraries',
    'add_option_elib_libraries'
) as $elib_hook ) {
    add_action(
        $elib_hook,
        'elib_invalidate_folder_counts',
        99,
        0
    );
}
foreach ( array('added_term_meta', 'updated_term_meta', 'deleted_term_meta') as $elib_hook ) {
    add_action(
        $elib_hook,
        function ( $meta_id, $term_id, $key ) {
            if ( $key === '_elib_library' ) {
                elib_invalidate_folder_counts();
            }
        },
        99,
        3
    );
}
/** Count distinct published articles in each ancestor, using bounded relationship batches. */
function elib_quality_folder_counts() {
    static $cache = array();
    $library = elib_view_library();
    $revision = (string) get_option( 'elib_folder_count_revision', 'initial' );
    $cache_key = 'elib_fc_' . md5( ELIB_VERSION . '|' . $library );
    $local_key = $library . '|' . $revision;
    $cacheable = !get_option( 'elib_restore_lock', false );
    if ( isset( $cache[$local_key] ) ) {
        return $cache[$local_key];
    }
    if ( $cacheable ) {
        $cached = get_transient( $cache_key );
        if ( is_array( $cached ) && ($cached['revision'] ?? null) === $revision && is_array( $cached['counts'] ?? null ) ) {
            return $cache[$local_key] = $cached['counts'];
        }
    }
    global $wpdb;
    $counts = array();
    $terms = get_terms( array(
        'taxonomy'   => 'elib_folder',
        'hide_empty' => false,
    ) );
    if ( is_wp_error( $terms ) || !$terms ) {
        return $counts;
    }
    $parents = array();
    $depths = array();
    $roots = array();
    $root_libraries = array();
    foreach ( $terms as $term ) {
        $parents[(int) $term->term_id] = (int) $term->parent;
    }
    // Only the current article's folder set is kept across batch boundaries.
    $commit = static function ( $folders ) use(
        &$counts,
        $parents,
        $library,
        $depths,
        $roots,
        &$root_libraries
    ) {
        if ( !$folders ) {
            return;
        }
        $seen = array();
        foreach ( $folders as $id => $unused ) {
            $visited = array();
            for ($depth = 0; $depth < 32 && isset( $parents[$id] ) && !isset( $visited[$id] ); ++$depth) {
                if ( !isset( $seen[$id] ) ) {
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                    $seen[$id] = true;
                }
                $visited[$id] = true;
                $id = $parents[$id];
            }
        }
    };
    $post_cursor = 0;
    $folder_cursor = 0;
    $current = 0;
    $folders = array();
    $batch = 1000;
    do {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
        $records = $wpdb->get_results( $wpdb->prepare(
            "SELECT tr.object_id AS post_id, tt.term_id AS folder_id, tr.term_taxonomy_id AS relationship_cursor\n            FROM {$wpdb->term_relationships} tr\n            INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id AND tt.taxonomy=%s\n            INNER JOIN {$wpdb->posts} p ON p.ID=tr.object_id AND p.post_type=%s AND p.post_status=%s\n            WHERE (tr.object_id > %d OR (tr.object_id = %d AND tr.term_taxonomy_id > %d))\n            ORDER BY tr.object_id ASC, tr.term_taxonomy_id ASC LIMIT %d",
            'elib_folder',
            'elib_article',
            'publish',
            $post_cursor,
            $post_cursor,
            $folder_cursor,
            $batch
        ) );
        // Never cache a partial count after a database error.
        if ( !is_array( $records ) || $wpdb->last_error ) {
            return array();
        }
        foreach ( $records as $record ) {
            $post_cursor = (int) $record->post_id;
            $folder_cursor = (int) $record->relationship_cursor;
            if ( $current !== $post_cursor ) {
                $commit( $folders );
                $folders = array();
                $current = $post_cursor;
            }
            $folders[(int) $record->folder_id] = true;
        }
    } while ( count( $records ) === $batch );
    $commit( $folders );
    // Bound cache size and avoid saving a result after a concurrent invalidation.
    if ( $cacheable && !get_option( 'elib_restore_lock', false ) && count( $counts ) <= 20000 && (string) get_option( 'elib_folder_count_revision', 'initial' ) === $revision ) {
        set_transient( $cache_key, array(
            'revision' => $revision,
            'counts'   => $counts,
        ), 300 );
    }
    return $cache[$local_key] = $counts;
}

/** Breadcrumb chain used only on real article/folder URLs; never fabricate ancestors. */
function elib_quality_crumbs() {
    if ( !is_singular( 'elib_article' ) && !is_tax( 'elib_folder' ) ) {
        return array();
    }
    $crumbs = array(array(get_bloginfo( 'name' ), home_url( '/' )));
    $library_id = elib_current_library_page_id();
    if ( $library_id && get_post_status( $library_id ) === 'publish' ) {
        $crumbs[] = array(get_the_title( $library_id ), get_permalink( $library_id ));
    }
    $post = ( is_singular( 'elib_article' ) ? get_queried_object() : null );
    $term_id = ( $post instanceof WP_Post ? elib_article_term_id( $post->ID ) : (( is_tax( 'elib_folder' ) ? (int) get_queried_object_id() : 0 )) );
    if ( $term_id ) {
        $ids = array_reverse( get_ancestors( $term_id, 'elib_folder', 'taxonomy' ) );
        $ids[] = $term_id;
        foreach ( $ids as $id ) {
            $term = get_term( (int) $id, 'elib_folder' );
            if ( $term instanceof WP_Term ) {
                $url = get_term_link( $term );
                if ( !is_wp_error( $url ) ) {
                    $crumbs[] = array($term->name, $url);
                }
            }
        }
    }
    if ( $post instanceof WP_Post ) {
        $title = $post->post_title;
        if ( function_exists( 'elib_translation_seo_context' ) ) {
            $context = elib_translation_seo_context();
            if ( !empty( $context['tab']['page_title'] ) ) {
                $title = $context['tab']['page_title'];
            }
        }
        $crumbs[] = array($title, elib_article_public_url( $post, (string) get_query_var( 'elib_lang', '' ) ));
    }
    return $crumbs;
}

/** Integrate with Rank Math instead of creating a second BreadcrumbList. */
add_filter( 'rank_math/snippet/breadcrumb', function ( $entity ) {
    $crumbs = elib_quality_crumbs();
    if ( !$crumbs || !is_array( $entity ) ) {
        return $entity;
    }
    $items = array();
    foreach ( $crumbs as $i => $crumb ) {
        $items[] = array(
            '@type'    => 'ListItem',
            'position' => $i + 1,
            'item'     => array(
                '@id'  => $crumb[1],
                'name' => $crumb[0],
            ),
        );
    }
    $entity['itemListElement'] = $items;
    // Keep Rank Math's existing schema ID, allowing the rest of the graph to refer to it.
    return $entity;
}, 30 );
/** Fallback only when no known SEO plugin is responsible for structured data. */
add_action( 'wp_head', function () {
    if ( defined( 'RANK_MATH_VERSION' ) || defined( 'WPSEO_VERSION' ) || class_exists( 'AIOSEO\\Plugin\\AIOSEO' ) ) {
        return;
    }
    $crumbs = elib_quality_crumbs();
    if ( !$crumbs ) {
        return;
    }
    $items = array();
    foreach ( $crumbs as $index => $crumb ) {
        $items[] = array(
            '@type'    => 'ListItem',
            'position' => $index + 1,
            'name'     => $crumb[0],
            'item'     => $crumb[1],
        );
    }
    echo '<script type="application/ld+json">' . wp_json_encode( array(
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $items,
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
}, 30 );