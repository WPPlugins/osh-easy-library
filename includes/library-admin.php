<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
function elib_library_admin_url(  $tab = 'customize', $args = array()  ) {
    return add_query_arg( array_merge( array(
        'post_type' => 'elib_article',
        'page'      => 'elib-libraries',
        'tab'       => $tab,
    ), $args ), admin_url( 'edit.php' ) );
}
