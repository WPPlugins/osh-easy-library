<?php

/** Freemius entitlement adapter. Never trust a locally simulated license. */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
function elib_has_license_provider() {
    return function_exists( 'oshlib_fs' );
}

function elib_pro_enabled() {
    if ( !elib_has_license_provider() ) {
        return false;
    }
    $sdk = oshlib_fs();
    return false;
}

function elib_license_recovery_url() {
    return 'https://dashboard.freemius.com/license-recovery/47680/osh-easy-library/';
}

function elib_upgrade_admin_url() {
    return admin_url( 'edit.php?post_type=elib_article&page=elib-upgrade' );
}

/** Separate the installed package from license entitlement: Free may have a valid key. */
function elib_license_install_state(  $sdk  ) {
    if ( !$sdk ) {
        return 'unavailable';
    }
    if ( $sdk->is_premium() && $sdk->can_use_premium_code() ) {
        return 'active';
    }
    if ( !$sdk->is_premium() && $sdk->is_registered() && $sdk->has_active_valid_license() && $sdk->can_use_premium_code() ) {
        return 'download';
    }
    if ( $sdk->is_registered() ) {
        return 'activate';
    }
    return 'connect';
}

/** Validate a key without changing its case or punctuation. SDK already unslashes it. */
function elib_validate_license_key(  $value  ) {
    if ( !is_string( $value ) ) {
        return false;
    }
    $value = trim( $value, " \t\r\n" );
    return ( preg_match( '/^[\\x21-\\x7E]{1,128}$/D', $value ) ? $value : false );
}

/** Dedicated, authenticated bridge to the bundled SDK's license activation handler.
 * The SDK ordinarily does not register its dialog/handler for an unlicensed Free package.
 * No developer credential, local entitlement override, or external plugin installation is used.
 */
add_action( 'wp_ajax_elib_activate_existing_license', 'elib_activate_existing_license' );
function elib_activate_existing_license() {
    if ( !current_user_can( 'manage_options' ) || !current_user_can( 'activate_plugins' ) || !elib_has_license_provider() ) {
        wp_send_json_error( array(
            'message' => 'Forbidden',
        ), 403 );
    }
    if ( !isset( $_POST['elib_nonce'], $_POST['security'] ) || !is_string( $_POST['elib_nonce'] ) || !is_string( $_POST['security'] ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid request.',
        ), 400 );
    }
    check_ajax_referer( 'elib_activate_existing_license', 'elib_nonce' );
    $sdk = oshlib_fs();
    if ( !$sdk->is_user_admin() || is_multisite() && $sdk->is_network_active() || !is_callable( array($sdk, '_activate_license_ajax_action') ) ) {
        wp_send_json_error( array(
            'message' => 'Activation unavailable in this context.',
        ), 403 );
    }
    $sdk->check_ajax_referer( 'activate_license' );
    // Limit this bridge to a single site's license key; no ownership changes or network-wide requests.
    $allowed = array(
        'action',
        'elib_nonce',
        'security',
        'license_key'
    );
    if ( array_diff( array_keys( $_POST ), $allowed ) || array_diff( array_keys( $_REQUEST ), $allowed ) || !empty( $_GET ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid request.',
        ), 400 );
    }
    // Use the same unslashed input reader as the SDK's activation handler. Keys
    // are opaque credentials: reject invalid input rather than rewriting it.
    $key = elib_validate_license_key( fs_request_get_raw( 'license_key', '', 'post' ) );
    $request_key = elib_validate_license_key( fs_request_get_raw( 'license_key', '' ) );
    if ( $key === false || $request_key === false || $request_key !== $key ) {
        wp_send_json_error( array(
            'message' => 'Invalid license key format.',
        ), 400 );
    }
    // The SDK validates the license remotely and persists its own authenticated install state.
    // This handler returns the SDK's JSON response and exits.
    $sdk->_activate_license_ajax_action();
    wp_send_json_error( array(
        'message' => 'No activation response.',
    ), 502 );
}

function elib_render_license_form(  $sdk  ) {
    if ( !current_user_can( 'activate_plugins' ) || !$sdk->is_user_admin() || is_multisite() && $sdk->is_network_active() ) {
        echo '<p>' . esc_html( elib_t( 'For network installations, contact the network administrator or install the Pro ZIP and use its license activation screen.', 'لتثبيت الشبكة، راجع مسؤول الشبكة أو ثبّت ملف Pro واستخدم شاشة تفعيل الترخيص فيه.' ) ) . '</p>';
        return;
    }
    $terms = 'https://freemius.com/terms/';
    $privacy = 'https://freemius.com/privacy/';
    echo '<form id="elib-license-key-form" method="post" action="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-loading="' . esc_attr( elib_t( 'Verifying…', 'جارٍ التحقق…' ) ) . '" data-error="' . esc_attr( elib_t( 'The license could not be activated. Check the key, site limit and internet connection. If the problem persists, contact the license issuer.', 'تعذر تفعيل الترخيص. تحقق من المفتاح وعدد المواقع المسموح بها والاتصال بالإنترنت. إذا استمرت المشكلة، تواصل مع الجهة التي أصدرت الترخيص.' ) ) . '" data-return="' . esc_url( add_query_arg( 'elib_license_checked', '1', elib_upgrade_admin_url() ) ) . '">';
    echo '<input type="hidden" name="action" value="elib_activate_existing_license"><input type="hidden" name="elib_nonce" value="' . esc_attr( wp_create_nonce( 'elib_activate_existing_license' ) ) . '"><input type="hidden" name="security" value="' . esc_attr( $sdk->get_ajax_security( 'activate_license' ) ) . '">';
    echo '<p><label for="elib-license-key"><strong>' . esc_html( elib_t( 'License key', 'مفتاح الترخيص' ) ) . '</strong></label></p><p><input id="elib-license-key" name="license_key" type="password" dir="ltr" autocomplete="off" spellcheck="false" autocapitalize="off" maxlength="128" required style="width:100%;max-width:440px"></p>';
    echo '<p class="description">' . esc_html( elib_t( 'By activating, you agree to send the key and essential site/account information to Freemius for license verification and updates. Optional marketing is not required.', 'بالتفعيل، توافق على إرسال المفتاح وبيانات الموقع والحساب اللازمة إلى Freemius للتحقق من الترخيص والتحديثات. لا يلزم الاشتراك في التسويق.' ) ) . ' <a href="' . esc_url( $terms ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Terms', 'الشروط' ) ) . '</a> · <a href="' . esc_url( $privacy ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Privacy', 'الخصوصية' ) ) . '</a></p>';
    echo '<p><button type="submit" class="button button-primary">' . esc_html( elib_t( 'Activate license', 'تفعيل الترخيص' ) ) . '</button></p><p id="elib-license-feedback" role="status" aria-live="polite" hidden></p></form><noscript><p>' . esc_html( elib_t( 'Enable JavaScript to activate here, or install Pro from a secure download link and activate there.', 'فعّل JavaScript للتفعيل هنا، أو ثبّت Pro من رابط تنزيل آمن وفعّل الترخيص فيه.' ) ) . '</p></noscript>';
}

/** Use the SDK's nonce-protected download route, never a public ZIP or embedded secret. */
function elib_render_license_install(  $sdk, $state  ) {
    if ( !$sdk ) {
        return;
    }
    echo '<section id="elib-existing-license" style="max-width:760px;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;margin:16px 0">';
    if ( $state === 'active' ) {
        echo '<h2>' . esc_html( elib_t( 'Your Pro license is active', 'ترخيص Pro فعال' ) ) . '</h2><p>' . esc_html( elib_t( 'No further installation is needed on this website.', 'لا يلزم تثبيت إضافي على هذا الموقع.' ) ) . '</p></section>';
        return;
    }
    echo '<h2>' . esc_html( elib_t( 'Activate your license', 'تفعيل الترخيص' ) ) . '</h2><p>' . esc_html( elib_t( 'Enter your purchase or nonprofit grant key. No new purchase or customer portal login is needed.', 'أدخل مفتاح الشراء أو مفتاح المنحة. لا يلزم شراء جديد أو تسجيل الدخول إلى بوابة العملاء.' ) ) . '</p>';
    if ( $state === 'download' ) {
        echo '<p><strong>' . esc_html( elib_t( 'License verified. Download Pro, then install it in WordPress.', 'تم التحقق من الترخيص. نزّل Pro ثم ثبّته في ووردبريس.' ) ) . '</strong></p>';
        if ( current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ) ) {
            echo '<p><a class="button button-primary" href="' . esc_url( $sdk->_get_latest_download_local_url() ) . '">' . esc_html( elib_t( 'Download OSH Easy Library Pro', 'تنزيل OSH Easy Library Pro' ) ) . '</a> <a class="button" href="' . esc_url( self_admin_url( 'plugin-install.php?tab=upload' ) ) . '">' . esc_html( elib_t( 'Upload and install Pro', 'رفع وتثبيت Pro' ) ) . '</a></p><p class="description">' . esc_html( elib_t( 'Upload the downloaded ZIP without extracting it. Activate Pro; if asked, use the same key. Do not delete the Free edition or library data. If no download is available, contact the license issuer for a secure download link.', 'ارفع ملف ZIP كما هو دون فك الضغط. فعّل Pro واستخدم المفتاح نفسه إذا طُلب. لا تحذف النسخة المجانية أو بيانات المكتبة. إذا لم يتوفر التنزيل، اطلب رابط تنزيل آمنًا من الجهة التي أصدرت الترخيص.' ) ) . '</p>';
        } else {
            echo '<p>' . esc_html( elib_t( 'Ask a WordPress administrator with plugin installation permissions to install Pro.', 'اطلب من مسؤول ووردبريس الذي لديه صلاحية تثبيت الإضافات تثبيت Pro.' ) ) . '</p>';
        }
    } else {
        if ( $sdk->is_pending_activation() ) {
            echo '<p class="notice notice-warning inline" style="padding:10px">' . esc_html( elib_t( 'Freemius is waiting for email confirmation. Follow its confirmation message, then return to this page. If no email arrives, contact the license issuer for a secure Pro download link.', 'ينتظر Freemius تأكيد البريد الإلكتروني. اتبع رسالة التأكيد ثم عد إلى هذه الصفحة. إذا لم تصل الرسالة، اطلب رابط تنزيل Pro آمنًا من الجهة التي أصدرت الترخيص.' ) ) . '</p>';
        } else {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status hint, not a license grant.
            if ( isset( $_GET['elib_license_checked'] ) && is_string( $_GET['elib_license_checked'] ) && sanitize_key( wp_unslash( $_GET['elib_license_checked'] ) ) === '1' ) {
                echo '<p class="notice notice-warning inline" style="padding:10px">' . esc_html( elib_t( 'No active license was confirmed yet. Check the key or contact the license issuer.', 'لم يتم تأكيد ترخيص فعال بعد. تحقق من المفتاح أو تواصل مع الجهة التي أصدرت الترخيص.' ) ) . '</p>';
            }
        }
        elib_render_license_form( $sdk );
    }
    echo '<details><summary>' . esc_html( elib_t( 'Other options and help', 'خيارات أخرى ومساعدة' ) ) . '</summary><p><a href="' . esc_url( elib_license_recovery_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Recover a purchased license by email', 'استعادة ترخيص شراء سابق بالبريد' ) ) . '</a> · <a href="https://customers.freemius.com/" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Customer portal', 'بوابة العملاء' ) ) . '</a> · <a href="' . esc_url( admin_url( 'edit.php?post_type=elib_article&page=elib-help#elib-help-licenses' ) ) . '">' . esc_html( elib_t( 'Installation help', 'مساعدة التثبيت' ) ) . '</a></p><p>' . esc_html( elib_t( 'Grant recipients who cannot activate here may request a secure Pro download link from the issuer; install Pro and activate with the same key.', 'إذا تعذر تفعيل المنحة هنا، اطلب رابط تنزيل Pro آمنًا من الجهة المانحة، ثم ثبّت Pro وفعّل المفتاح نفسه.' ) ) . '</p></details></section>';
}

function elib_license_menu_title() {
    return ( elib_pro_enabled() ? elib_t( 'Subscription & License', 'الاشتراك والترخيص' ) : elib_t( 'Upgrade & License', 'الترقية والترخيص' ) );
}

function elib_license_snapshot(  $sdk  ) {
    $license = ( $sdk && $sdk->is_registered() ? $sdk->_get_license() : null );
    if ( !is_object( $license ) ) {
        return array(
            'license'      => null,
            'subscription' => null,
            'days'         => null,
            'renewal'      => 'unknown',
            'quota'        => null,
            'used'         => null,
            'local'        => null,
        );
    }
    $sub = ( method_exists( $sdk, '_get_subscription' ) ? $sdk->_get_subscription( $license->id ) : null );
    $expiration = ( $license->is_lifetime() ? false : strtotime( (string) $license->expiration ) );
    $days = ( $expiration === false ? null : (int) ceil( ($expiration - time()) / 86400 ) );
    $renewal = 'unknown';
    if ( $license->is_lifetime() ) {
        $renewal = 'not_required';
    } elseif ( is_object( $sub ) ) {
        if ( $sub->is_canceled() ) {
            $renewal = 'off';
        } elseif ( $sub->is_active() ) {
            $renewal = 'on';
        } elseif ( !empty( $sub->next_payment ) ) {
            $renewal = 'pending';
        }
    }
    $quota = ( $license->is_unlimited() ? null : max( 0, (int) $license->quota ) );
    $local = max( 0, (int) $license->activated_local );
    $used = max( 0, (int) $license->activated ) + (( !empty( $license->is_free_localhost ) ? 0 : $local ));
    return array(
        'license'      => $license,
        'subscription' => $sub,
        'days'         => $days,
        'renewal'      => $renewal,
        'quota'        => $quota,
        'used'         => $used,
        'local'        => $local,
    );
}

function elib_renewal_label(  $state  ) {
    $labels = array(
        'on'           => array('Enabled', 'مفعّل'),
        'off'          => array('Disabled', 'غير مفعّل'),
        'pending'      => array('Payment or sync pending', 'الدفع أو المزامنة قيد الانتظار'),
        'not_required' => array('Not required', 'غير مطلوب'),
        'unknown'      => array('Not confirmed — check your account', 'غير مؤكد — راجع حسابك'),
    );
    $label = $labels[$state] ?? $labels['unknown'];
    return elib_t( $label[0], $label[1] );
}

function elib_license_notice_text(  $snapshot, $active  ) {
    $license = $snapshot['license'];
    $days = $snapshot['days'];
    if ( !$license ) {
        return '';
    }
    if ( !empty( $license->is_cancelled ) && !$active ) {
        return elib_t( 'This license is no longer active. Your library content and saved settings are retained.', 'لم يعد هذا الترخيص فعالًا. محتويات مكتبتك وإعداداتها محفوظة.' );
    }
    if ( $days === null ) {
        return '';
    }
    if ( $license->is_expired() ) {
        return ( $active ? elib_t( 'Your license has expired. Check your account for renewal details.', 'انتهت صلاحية الترخيص. راجع حسابك لمعرفة تفاصيل التجديد.' ) : elib_t( 'Your license has expired. All content and saved Pro settings are retained. Renew or activate a valid license to restore Pro features.', 'انتهت صلاحية الترخيص. جميع المحتويات وإعدادات Pro محفوظة. جدد الاشتراك أو فعّل ترخيصًا صالحًا لاستعادة الميزات المدفوعة.' ) );
    }
    if ( $days > 30 ) {
        return '';
    }
    if ( $snapshot['renewal'] === 'on' ) {
        return sprintf( elib_t( 'Your license expires in %d days. Automatic renewal is enabled; check your payment details in your account.', 'ينتهي الترخيص خلال %d يومًا. التجديد التلقائي مفعّل؛ تحقق من بيانات الدفع في حسابك.' ), max( 0, $days ) );
    }
    if ( $snapshot['renewal'] === 'off' ) {
        return sprintf( elib_t( 'Your license expires in %d days and automatic renewal is off. Renew manually to keep Pro.', 'ينتهي الترخيص خلال %d يومًا والتجديد التلقائي غير مفعّل. جدد يدويًا للاستمرار في استخدام Pro.' ), max( 0, $days ) );
    }
    return sprintf( elib_t( 'Your license expires in %d days. Check the renewal status in your account.', 'ينتهي الترخيص خلال %d يومًا. تحقق من حالة التجديد في حسابك.' ), max( 0, $days ) );
}

add_action( 'admin_menu', function () {
    add_submenu_page(
        'edit.php?post_type=elib_article',
        elib_license_menu_title(),
        elib_license_menu_title(),
        'manage_options',
        'elib-upgrade',
        'elib_upgrade_page'
    );
} );
// Keep SDK account routes/actions AND their parent menu entry registered. Hide only the visual duplicate.
function elib_sdk_account_menu_slug() {
    if ( !elib_has_license_provider() ) {
        return '';
    }
    $sdk = oshlib_fs();
    if ( !$sdk->is_registered() ) {
        return '';
    }
    $query = wp_parse_url( $sdk->get_account_url(), PHP_URL_QUERY );
    $args = array();
    parse_str( (string) $query, $args );
    return ( isset( $args['page'] ) && is_string( $args['page'] ) ? $args['page'] : '' );
}

add_filter( 'submenu_file', function ( $file ) {
    $account = elib_sdk_account_menu_slug();
    return ( $account && $file === $account ? 'elib-upgrade' : $file );
} );
add_action( 'admin_notices', function () {
    if ( !current_user_can( 'manage_options' ) || !elib_has_license_provider() ) {
        return;
    }
    $screen = get_current_screen();
    $sdk = oshlib_fs();
    $account = elib_sdk_account_menu_slug();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    $page = ( isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '' );
    if ( $account && $page === $account ) {
        echo '<p><a class="button" href="' . esc_url( elib_upgrade_admin_url() ) . '">' . esc_html( elib_t( 'Back to subscription & license', 'العودة إلى الاشتراك والترخيص' ) ) . '</a></p>';
        return;
    }
    if ( !$screen || $screen->post_type !== 'elib_article' || $page === 'elib-upgrade' ) {
        return;
    }
    $message = elib_license_notice_text( elib_license_snapshot( $sdk ), elib_pro_enabled() );
    if ( $message !== '' ) {
        echo '<div class="notice notice-warning"><p>' . esc_html( $message ) . ' <a href="' . esc_url( elib_upgrade_admin_url() ) . '">' . esc_html( elib_license_menu_title() ) . '</a></p></div>';
    }
} );
function elib_upgrade_page() {
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    $sdk = ( elib_has_license_provider() ? oshlib_fs() : null );
    $active = elib_pro_enabled();
    $install_state = elib_license_install_state( $sdk );
    $snapshot = elib_license_snapshot( $sdk );
    $license = $snapshot['license'];
    echo '<div class="wrap" dir="' . (( elib_admin_lang() === 'ar' ? 'rtl' : 'ltr' )) . '">';
    elib_admin_brand( $active );
    echo '<h1>OSH Easy Library — ' . esc_html( elib_license_menu_title() ) . '</h1>';
    elib_render_license_install( $sdk, $install_state );
    echo '<section style="max-width:760px;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;margin:16px 0"><h2>' . esc_html( elib_t( 'Your subscription', 'اشتراكك' ) ) . '</h2>';
    echo '<p>' . esc_html( elib_t( 'Current feature access: ', 'الميزات المتاحة حاليًا: ' ) ) . '<strong>' . (( $active ? 'Pro' : 'Free' )) . '</strong></p>';
    $message = elib_license_notice_text( $snapshot, $active );
    if ( $message !== '' ) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html( $message ) . '</p></div>';
    }
    if ( is_object( $license ) ) {
        $date = ( $license->is_lifetime() ? elib_t( 'No expiration date', 'غير محدد المدة' ) : (string) $license->expiration );
        echo '<p>' . esc_html( elib_t( 'License expiration: ', 'انتهاء الترخيص: ' ) ) . '<bdi>' . esc_html( $date ) . '</bdi></p>';
        $plan_names = array(
            1  => 'Personal',
            5  => 'Business',
            10 => 'Agency',
        );
        $quota = $snapshot['quota'];
        $name = ( $quota !== null && isset( $plan_names[$quota] ) ? $plan_names[$quota] : 'Pro' );
        if ( $license->is_lifetime() ) {
            $name = elib_t( 'Pro — non-expiring license', 'Pro — ترخيص غير محدد المدة' );
        }
        echo '<p>' . esc_html( elib_t( 'License: ', 'الترخيص: ' ) ) . '<bdi>' . esc_html( $name ) . '</bdi></p>';
        echo '<p>' . esc_html( elib_t( 'Automatic renewal: ', 'التجديد التلقائي: ' ) ) . esc_html( elib_renewal_label( $snapshot['renewal'] ) ) . '</p>';
        if ( $snapshot['renewal'] === 'on' && !empty( $snapshot['subscription']->next_payment ) ) {
            echo '<p>' . esc_html( elib_t( 'Next payment: ', 'الدفعة التالية: ' ) ) . '<bdi>' . esc_html( $snapshot['subscription']->next_payment ) . '</bdi></p>';
        }
        echo '<p>' . esc_html( elib_t( 'Sites using the license quota: ', 'المواقع المحتسبة ضمن حصة الترخيص: ' ) ) . '<bdi>' . esc_html( $snapshot['used'] . ' / ' . (( $quota === null ? elib_t( 'Unlimited', 'غير محدود' ) : $quota )) ) . '</bdi></p>';
        echo '<p class="description">' . esc_html( elib_t( 'Counts reflect the last license sync. To activate another website, install OSH Easy Library and use the same license key; follow the Pro installation prompts.', 'الأعداد وفق آخر مزامنة للترخيص. لتفعيل موقع آخر، ثبّت OSH Easy Library واستخدم مفتاح الترخيص نفسه ثم اتبع تعليمات تثبيت Pro.' ) ) . '</p>';
        if ( !empty( $license->is_free_localhost ) ) {
            echo '<p class="description">' . esc_html( sprintf( elib_t( 'Local website activations: %d (not counted against quota).', 'تفعيلات المواقع المحلية: %d (لا تُحتسب ضمن الحصة).' ), $snapshot['local'] ) ) . '</p>';
        }
    }
    if ( $sdk && $sdk->is_registered() ) {
        echo '<details><summary>' . esc_html( elib_t( 'Account management', 'إدارة الحساب' ) ) . '</summary><p><a class="button" href="' . esc_url( $sdk->get_account_url() ) . '">' . esc_html( elib_t( 'Manage account and license', 'إدارة الحساب والترخيص' ) ) . '</a> <a class="button" href="' . esc_url( $sdk->_get_sync_license_url() ) . '">' . esc_html( elib_t( 'Sync license', 'مزامنة الترخيص' ) ) . '</a>';
        echo '</p><p><a href="https://customers.freemius.com/" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Customer portal — downloads, invoices and subscriptions', 'بوابة العملاء — التحميل والفواتير والاشتراكات' ) ) . '</a></p></details>';
    }
    echo '</section>';
    if ( $install_state === 'download' ) {
        echo '<p>' . esc_html( elib_t( 'You already have a valid license. Complete the installation above instead of purchasing again.', 'لديك ترخيص صالح بالفعل. أكمل التثبيت أعلاه بدل الشراء مرة أخرى.' ) ) . '</p>';
    }
    echo '<p class="description">' . esc_html( elib_t( 'Annual subscriptions. Prices exclude applicable taxes.', 'اشتراكات سنوية. الأسعار لا تشمل الضرائب المطبقة.' ) ) . '</p>';
    $free = array(
        array('One combined library', 'مكتبة عامة واحدة'),
        array('Unlimited articles and folders', 'مقالات ومجلدات غير محدودة'),
        array('Multilingual tabs and SEO', 'تبويبات متعددة اللغات وتحسين الظهور'),
        array('Search, copy, print and reading time', 'البحث والنسخ والطباعة ومدة القراءة'),
        array('Built-in palettes and tags', 'الألوان الجاهزة والوسوم'),
        array('Manual backup and restore', 'النسخ الاحتياطي والاستعادة اليدوية'),
        array('Arrow ordering', 'الترتيب بالأسهم')
    );
    $pro = array(
        array('All Free features', 'جميع ميزات Free'),
        array('Unlimited independent libraries per site', 'مكتبات مستقلة غير محدودة لكل موقع'),
        array('Custom palettes and display settings', 'الألوان المخصصة وإعدادات العرض'),
        array('Listening and drag-and-drop ordering', 'الاستماع والترتيب بالسحب والإفلات'),
        array('Scoped shortcodes and sidebars', 'تخصيص الرموز القصيرة والقائمة الجانبية'),
        array('Library analytics and CSV reports', 'إحصائيات المكتبة وتقارير CSV'),
        array('Premium updates with active license', 'تحديثات Pro مع ترخيص فعال')
    );
    echo '<div id="elib-subscription-plans" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px;max-width:1180px">';
    foreach ( array(
        array(
            'Free',
            0,
            0,
            $free,
            0
        ),
        array(
            'Personal',
            29,
            1,
            $pro,
            131959
        ),
        array(
            'Business',
            85,
            5,
            $pro,
            131960
        ),
        array(
            'Agency',
            120,
            10,
            $pro,
            131961
        )
    ) as $plan ) {
        echo '<section style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;display:flex;flex-direction:column"><h2>' . esc_html( $plan[0] ) . '</h2><p style="font-size:26px;font-weight:600;margin:8px 0">€' . esc_html( $plan[1] ) . ' <small style="font-size:13px">' . esc_html( ( $plan[1] ? elib_t( '/ year', '/ سنة' ) : elib_t( 'forever', 'دائمًا' ) ) ) . '</small></p>';
        if ( $plan[2] ) {
            echo '<p><strong>' . esc_html( $plan[2] . ' ' . elib_t( 'site(s)', 'موقع' ) ) . '</strong></p>';
        }
        echo '<ul style="list-style:disc;padding-inline-start:20px;flex:1">';
        foreach ( $plan[3] as $f ) {
            echo '<li>' . esc_html( elib_t( $f[0], $f[1] ) ) . '</li>';
        }
        echo '</ul>';
        if ( !$active && !$plan[2] ) {
            echo '<p><strong>' . esc_html( elib_t( 'Current access', 'الميزات الحالية' ) ) . '</strong></p>';
        } elseif ( $active && $plan[2] && $license && $snapshot['quota'] === $plan[2] && !$license->is_lifetime() ) {
            echo '<p><strong>' . esc_html( elib_t( 'Current plan', 'اشتراكك الحالي' ) ) . '</strong></p>';
        } elseif ( $active && $plan[2] && $sdk ) {
            echo '<p><a class="button" href="' . esc_url( $sdk->get_account_url() ) . '">' . esc_html( elib_t( 'Manage or change plan', 'إدارة الاشتراك أو تغييره' ) ) . '</a></p>';
        } elseif ( $plan[2] && $install_state === 'download' ) {
            echo '<p><a class="button" href="#elib-existing-license">' . esc_html( elib_t( 'Complete Pro installation', 'إكمال تثبيت Pro' ) ) . '</a></p>';
        } elseif ( $plan[2] && $sdk ) {
            echo '<p><a class="button button-primary" href="' . esc_url( $sdk->checkout_url( WP_FS__PERIOD_ANNUALLY, false, array(
                'pricing_id'   => $plan[4],
                'licenses'     => $plan[2],
                'currency'     => 'eur',
                'show_monthly' => 'false',
            ) ) ) . '">' . esc_html( elib_t( 'Choose annual subscription', 'اختيار الاشتراك السنوي' ) ) . '</a></p>';
        }
        echo '</section>';
    }
    echo '</div><section style="max-width:760px;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;margin-top:16px"><h2>' . esc_html( elib_t( 'OSH Easy Library for Nonprofits', 'منح المؤسسات غير الربحية' ) ) . '</h2><p style="font-size:24px;font-weight:600;margin:8px 0">€0</p><p>' . esc_html( elib_t( 'We support eligible nonprofit organizations with free access to OSH Easy Library Pro.', 'ندعم المؤسسات غير الربحية المؤهلة من خلال توفير OSH Easy Library Pro مجانًا.' ) ) . '</p><ul style="list-style:disc;padding-inline-start:20px">';
    foreach ( array(
        array('100% grant for one website', 'منحة بنسبة 100% لموقع واحد'),
        array('All Pro features and unlimited libraries', 'جميع ميزات Pro ومكتبات غير محدودة'),
        array('Premium updates while eligible', 'تحديثات Pro ما دامت المؤسسة مؤهلة'),
        array('Individual application and approval required', 'يخضع الطلب للمراجعة والموافقة الفردية')
    ) as $item ) {
        echo '<li>' . esc_html( elib_t( $item[0], $item[1] ) ) . '</li>';
    }
    echo '</ul><p>' . esc_html( elib_t( 'No purchase or payment card is required. After approval, use the license key issued to your organization.', 'لا يلزم شراء أو بطاقة دفع. بعد الموافقة استخدم مفتاح الترخيص الصادر لمؤسستك.' ) ) . '</p>';
    if ( $sdk && $install_state !== 'active' ) {
        echo '<p><a class="button" href="#elib-existing-license" data-elib-focus-license>' . esc_html( elib_t( 'Enter grant license key', 'إدخال مفتاح المنحة' ) ) . '</a></p>';
    }
    $grant_url = apply_filters( 'elib_nonprofit_application_url', 'https://forms.gle/a2bRggKnxKE5M26q9' );
    if ( is_string( $grant_url ) && wp_parse_url( $grant_url, PHP_URL_SCHEME ) === 'https' && wp_parse_url( $grant_url, PHP_URL_HOST ) ) {
        echo '<p><a class="button button-primary" href="' . esc_url( $grant_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Apply for a grant', 'طلب الحصول على منحة' ) ) . '</a></p><p class="description">' . esc_html( elib_t( 'Opens an external Google form. No site data is submitted automatically.', 'يفتح نموذج Google خارجيًا. لا تُرسل بيانات الموقع تلقائيًا.' ) ) . '</p>';
    }
    echo '</section></div>';
}

add_action( 'admin_menu', function () {
    global $submenu;
    $parent = 'edit.php?post_type=elib_article';
    if ( empty( $submenu[$parent] ) ) {
        return;
    }
    $order = array(
        $parent,
        'post-new.php?post_type=elib_article',
        'edit-tags.php?taxonomy=elib_folder&amp;post_type=elib_article',
        'elib-libraries',
        'elib-order',
        'edit-tags.php?taxonomy=elib_tag&amp;post_type=elib_article',
        'elib-settings',
        'elib-backup',
        'elib-help',
        'elib-upgrade'
    );
    $ranks = array_flip( array_map( 'html_entity_decode', $order ) );
    $entries = $submenu[$parent];
    $sort = array();
    $other = array();
    foreach ( $entries as $entry ) {
        $slug = html_entity_decode( $entry[2] );
        if ( isset( $ranks[$slug] ) ) {
            $sort[$ranks[$slug]] = $entry;
        } else {
            $other[] = $entry;
        }
    }
    ksort( $sort );
    $submenu[$parent] = array_merge( array_values( $sort ), $other );
}, PHP_INT_MAX );
// Do not remove the SDK submenu from WordPress's routing data. Its account URL must remain usable.
add_action( 'admin_enqueue_scripts', function ( $hook ) {
    if ( current_user_can( 'manage_options' ) ) {
        wp_enqueue_style(
            'elib-license-menu',
            ELIB_URL . 'assets/license-menu.css',
            array(),
            ELIB_VERSION
        );
    }
    if ( current_user_can( 'manage_options' ) && strpos( (string) $hook, 'elib-upgrade' ) !== false ) {
        wp_enqueue_script(
            'elib-license-entry',
            ELIB_URL . 'assets/license-entry.js',
            array(),
            ELIB_VERSION,
            true
        );
    }
} );