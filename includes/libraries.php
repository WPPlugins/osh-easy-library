<?php

/** Independent public library views. Library membership is inherited from the top-level folder. */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Advanced views require an active Freemius entitlement.
function elib_advanced_views() {
    return false;
}

/** Only the separate premium package resolves linked page profiles. */
function elib_page_profile(  $id  ) {
    return array();
}

function elib_current_library_page_id() {
    return absint( get_option( 'elib_library_page', 0 ) );
}

/** An empty key means the combined view. Context is request-local; shortcodes restore it. */
function elib_view_context() {
    return array();
}

function elib_view_library() {
    return (string) (elib_view_context()['key'] ?? '');
}

function elib_view_item_visible(  $item  ) {
    return true;
}

function elib_view_language(  $value  ) {
    return $value;
}

function elib_view_appearance(  $settings  ) {
    return $settings;
}

function elib_clean_view_settings(  $raw, $palettes = null  ) {
    $raw = ( is_array( $raw ) ? $raw : array() );
    $out = array();
    $lang = $raw['language'] ?? '';
    $palette = $raw['palette'] ?? '';
    if ( is_string( $lang ) && isset( elib_public_languages()[$lang] ) ) {
        $out['language'] = $lang;
    }
    if ( is_string( $palette ) && isset( ( $palettes ?? elib_appearance_palettes() )[$palette] ) ) {
        $out['palette'] = $palette;
    }
    $tools = ( is_array( $raw['tools'] ?? null ) ? $raw['tools'] : array() );
    foreach ( array_keys( elib_tool_defaults() ) as $tool ) {
        $v = $tools[$tool] ?? '';
        if ( in_array( $v, array(
            '0',
            '1',
            0,
            1
        ), true ) ) {
            $out['tools'][$tool] = (int) $v;
        }
    }
    return $out;
}

/** Sanitize portable registry and page profiles before restoring any data. */
function elib_clean_library_registry(  $raw, $palettes = null  ) {
    $out = array();
    if ( !is_array( $raw ) ) {
        return $out;
    }
    foreach ( $raw as $key => $record ) {
        if ( !is_string( $key ) || !preg_match( '/^[a-z][a-z0-9-]{0,59}$/', $key ) || !is_array( $record ) || !is_string( $record['name'] ?? null ) ) {
            continue;
        }
        $name = sanitize_text_field( $record['name'] );
        if ( $name !== '' ) {
            $out[$key] = array_merge( array(
                'name' => $name,
            ), elib_clean_view_settings( $record, $palettes ) );
        }
    }
    return $out;
}

function elib_clean_page_profiles(  $raw, $libs, $palettes = null  ) {
    $out = array();
    if ( !is_array( $raw ) ) {
        return $out;
    }
    foreach ( $raw as $path => $record ) {
        $path = (string) $path;
        if ( !is_array( $record ) || $path === '' || strlen( $path ) > 1000 ) {
            continue;
        }
        $key = $record['library'] ?? '';
        if ( !is_string( $key ) || $key !== '' && $key !== 'default' && !isset( $libs[$key] ) ) {
            continue;
        }
        $clean = implode( '/', array_map( 'sanitize_title', explode( '/', $path ) ) );
        if ( $clean !== $path ) {
            continue;
        }
        $out[$path] = array_merge( array(
            'library' => $key,
        ), elib_clean_view_settings( $record, $palettes ) );
    }
    return $out;
}

/** Scope the database query before applying its limit. Final membership is checked on each hit. */
function elib_search_library_tax_query(  $root = 0  ) {
    if ( !$root ) {
        return array();
    }
    return array(array(
        'taxonomy'         => 'elib_folder',
        'field'            => 'term_id',
        'terms'            => array((int) $root),
        'include_children' => true,
    ));
}

require_once ELIB_PATH . 'includes/library-admin.php';