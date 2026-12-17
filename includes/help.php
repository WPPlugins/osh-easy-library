<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
function elib_help_menu() {
    add_submenu_page(
        'edit.php?post_type=elib_article',
        elib_t( 'Help & Documentation', 'التعليمات والمساعدة' ),
        elib_t( 'Help', 'التعليمات' ),
        'edit_posts',
        'elib-help',
        'elib_help_page'
    );
}

add_action( 'admin_menu', 'elib_help_menu' );
function elib_help_assets(  $hook  ) {
    if ( strpos( (string) $hook, 'elib-help' ) === false && strpos( (string) $hook, 'elib-libraries' ) === false ) {
        return;
    }
    wp_enqueue_style(
        'elib-help',
        ELIB_URL . 'assets/help.css',
        array(),
        ELIB_VERSION
    );
}

add_action( 'admin_enqueue_scripts', 'elib_help_assets' );
function elib_help_page() {
    if ( !current_user_can( 'edit_posts' ) ) {
        return;
    }
    $is_ar = elib_admin_lang() === 'ar';
    $page_id = absint( get_option( 'elib_library_page', 0 ) );
    $home = ( $page_id ? get_permalink( $page_id ) : '' );
    echo '<div class="wrap elib-help-wrap" dir="' . (( $is_ar ? 'rtl' : 'ltr' )) . '">';
    elib_admin_brand();
    echo '<h1>OSH Easy Library — ' . esc_html( elib_t( 'Help & Documentation', 'التعليمات والمساعدة' ) ) . '</h1>';
    echo '<p class="elib-help-lead">' . esc_html( elib_t( 'Get started, arrange your library and create a shortcode for any page.', 'ابدأ بإنشاء مكتبتك، ورتّب محتواها، ثم أنشئ رمزًا قصيرًا لعرضها في أي صفحة.' ) ) . '</p>';
    echo '<nav class="elib-help-nav" aria-label="' . esc_attr( elib_t( 'Help sections', 'أقسام التعليمات' ) ) . '">';
    foreach ( array(
        'start'      => array('Quick start', 'البدء السريع'),
        'folders'    => array('Folders and articles', 'المجلدات والمقالات'),
        'libraries'  => array('Independent libraries (Pro)', 'المكتبات المستقلة (Pro)'),
        'shortcodes' => array('Shortcodes', 'الرموز القصيرة'),
        'sidebar'    => array('Sidebar', 'القائمة الجانبية'),
        'appearance' => array('Appearance', 'المظهر'),
        'listening'  => array('SEO and listening (Pro)', 'SEO والاستماع (Pro)'),
        'backup'     => array('Backup & Restore', 'النسخ الاحتياطي والاستعادة'),
        'analytics'  => array('Analytics (Pro)', 'الإحصائيات والتحليلات (Pro)'),
        'licenses'   => array('Subscriptions and licenses', 'الاشتراكات والتراخيص'),
        'faq'        => array('Questions', 'أسئلة شائعة'),
    ) as $section => $labels ) {
        echo '<a href="#elib-help-' . esc_attr( $section ) . '">' . esc_html( ( $is_ar ? $labels[1] : $labels[0] ) ) . '</a>';
    }
    echo '</nav><p class="description">' . esc_html( elib_t( 'In Pro, independent library and page settings can override the general defaults. Custom palettes are also a Pro feature.', 'في Pro يمكن تخصيص إعدادات المكتبات المستقلة والصفحات بدل الإعدادات العامة، كما تتوفر الألوان المخصصة.' ) ) . '</p>';
    echo '<section class="elib-help-card" id="elib-help-start"><h2>' . esc_html( elib_t( 'Quick start', 'البدء السريع' ) ) . '</h2><ol>';
    foreach ( array(
        array('Install and activate OSH Easy Library from Plugins → Add New in WordPress.', 'ثبّت OSH Easy Library وفعّلها من الإضافات ← أضف جديدًا في ووردبريس.'),
        array('Create a WordPress page and give it a title (for example, Library).', 'أنشئ صفحة جديدة في ووردبريس وسمّها مثلًا «المكتبة».'),
        array('Publish the page, then select it in OSH Easy Library → Settings; the library appears automatically.', 'انشر الصفحة، ثم اخترها من OSH Easy Library ← الإعدادات، وستظهر المكتبة فيها تلقائيًا.'),
        array('Alternatively, add [osh_easy_library] to any other WordPress page to display the library there.', 'بدلًا من ذلك، يمكنك وضع [osh_easy_library] في أي صفحة أخرى لعرض المكتبة فيها.'),
        array('Create folders and subfolders in OSH Easy Library → Folders.', 'أنشئ المجلدات والفروع من OSH Easy Library ← المجلدات.'),
        array('Add an article, choose its folder, and publish it.', 'أضف مقالًا، واختر مجلده، ثم انشره.')
    ) as $step ) {
        echo '<li>' . esc_html( ( $is_ar ? $step[1] : $step[0] ) ) . '</li>';
    }
    echo '</ol>';
    if ( $home ) {
        echo '<p><a href="' . esc_url( $home ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Open your library page', 'فتح صفحة المكتبة' ) ) . '</a></p>';
    }
    echo '</section>';
    echo '<section class="elib-help-card" id="elib-help-folders"><h2>' . esc_html( elib_t( 'Folders and articles', 'المجلدات والمقالات' ) ) . '</h2>';
    echo '<p>' . esc_html( elib_t( 'Folders can have subfolders, and each folder can contain articles. An article may have one content area or several optional tabs. Tab labels may represent explanations, sources or language variants.', 'يمكن إنشاء مجلدات داخل مجلدات أخرى وإضافة المقالات إليها. وقد يحتوي المقال على نص واحد أو عدة تبويبات اختيارية للشروح أو المصادر أو النسخ اللغوية.' ) ) . '</p>';
    echo '<p><strong>' . esc_html( elib_t( 'Multilingual tabs:', 'تبويبات «لغات متعددة»:' ) ) . '</strong> ' . esc_html( elib_t( 'Select Multilingual for EACH language version of the same article, provide its unique language code (for example ar or nl), and save. Each language gets its own URL. Use General content for explanations or sources that do not need a separate language URL.', 'اختر «لغات متعددة» لكل تبويب يمثل نسخة من المقال بلغة مستقلة، وحدد رمز اللغة مثل ar أو nl ثم احفظ. تحصل كل لغة على رابط مستقل. استخدم «محتوى عادي» للشروح والمصادر التي لا تحتاج إلى رابط خاص بلغة معينة.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'Use Arrange Library to change the display order. Use arrows in Free or arrows and drag-and-drop in Pro.', 'استخدم «ترتيب المكتبة» لتغيير ترتيب العناصر، تتوفر الأسهم في Free، والأسهم والسحب والإفلات في Pro.' ) ) . '</p></section>';
    echo '<section class="elib-help-card" id="elib-help-libraries"><h2>' . esc_html( elib_t( 'Independent libraries (Pro)', 'المكتبات المستقلة (Pro)' ) ) . '</h2><ol>';
    foreach ( array(
        array('Open OSH Easy Library → Manage Libraries. All existing folders and unfiled articles start in the default library. Assign a folderless article directly to a library in its editor.', 'افتح OSH Easy Library ← إدارة المكتبات. تبدأ المجلدات والمقالات بلا مجلد في المكتبة الافتراضية. يمكن ربط المقال بلا مجلد مباشرة بمكتبة من محرره.'),
        array('Create a library with a name and a stable identifier starting with a Latin letter, e.g. manuals. Choose its interface language, palette and tool visibility, or select Same settings to use the global settings.', 'أنشئ مكتبة باسم ومعرف ثابت يبدأ بحرف لاتيني مثل manuals. اختر لغة الواجهة والألوان والأدوات أو اختر «نفس الإعدادات» لاستخدام الإعدادات العامة.'),
        array('Assign one or more top-level folders to the new library. Their subfolders and articles follow automatically. No article URLs are changed. An article assigned to several folders belongs to its deepest folder (lowest ID if tied).', 'اربط مجلدًا رئيسيًا أو أكثر بالمكتبة الجديدة. تتبعه الفروع والمقالات تلقائيًا دون تغيير روابطها. المقال المرتبط بعدة مجلدات يتبع الأعمق (المعرف الأصغر عند التعادل).'),
        array('In Manage Libraries → Linking, select a page for a library and link it. The page uses the library settings unless it already has a saved page override. Article tools follow the library on the article’s own URL.', 'في إدارة المكتبات ← الربط، اختر صفحة لكل مكتبة واربطها. تستخدم الصفحة إعدادات المكتبة ما لم تكن لها إعدادات عرض سابقة. تتبع أدوات المقال إعدادات مكتبته عند فتح رابطه المستقل.'),
        array('For an explicit library shortcode use [osh_easy_library library="manuals"]. A bare [osh_easy_library] without page settings shows all public libraries. You may combine library and folder parameters when the folder belongs to that library.', 'استخدم [osh_easy_library library="manuals"] لعرض مكتبة معينة. يعرض [osh_easy_library] دون إعدادات صفحة جميع المكتبات العامة. يمكن الجمع بين library وfolder عندما ينتمي المجلد إلى المكتبة.'),
        array('Independent libraries are public collections, not private access controls. When advanced views are disabled, pages display all public library content; stored settings are retained.', 'المكتبات المستقلة مجموعات عامة وليست نظام صلاحيات. عند تعطيل العرض المتقدم تظهر المحتويات العامة مجتمعة وتبقى الإعدادات محفوظة.'),
        array('Backups preserve library identifiers, folder assignments and page profiles by page path. WordPress pages themselves must be backed up separately; recreate the same paths when restoring to a new site.', 'يحفظ النسخ الاحتياطي معرفات المكتبات وارتباطات المجلدات وإعدادات الصفحات حسب مسارها. يجب نسخ صفحات ووردبريس نفسها بشكل مستقل وإعادة إنشائها بالمسارات نفسها عند النقل.')
    ) as $step ) {
        echo '<li>' . esc_html( elib_t( $step[0], $step[1] ) ) . '</li>';
    }
    echo '</ol>';
    echo '</section>';
    echo '<section class="elib-help-card" id="elib-help-shortcodes"><h2>' . esc_html( elib_t( 'Shortcodes', 'الرموز القصيرة' ) ) . '</h2>';
    echo '<p>' . esc_html( elib_t( 'Copy a shortcode and paste it into a WordPress page. Pro can display only a selected folder and its descendants. You can choose the search scope below the search bar.', 'انسخ الرمز القصير والصقه داخل صفحة ووردبريس. تتيح Pro اختيار مجلد لعرضه مع فروعه فقط، ويمكن تحديد نطاق البحث أسفل شريط البحث.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'Pro includes a shortcode generator under Manage Libraries.', 'تتضمن Pro مولد الرموز القصيرة في إدارة المكتبات.' ) ) . '</p>';
    echo '<p class="description">' . esc_html( elib_t( 'Upgrading from an earlier pre-release build? Replace the old [easy_library] shortcode in existing pages or page-builder widgets with [osh_easy_library], keeping its attributes. Your saved library data is unchanged.', 'هل تحدّث من إصدار تجريبي سابق؟ استبدل الرمز القديم [easy_library] في الصفحات أو عناصر منشئ الصفحات بالرمز [osh_easy_library] مع إبقاء خصائصه. لا تتغير بيانات المكتبة المحفوظة.' ) ) . '</p>';
    echo '<h3>' . esc_html( elib_t( 'Examples', 'أمثلة' ) ) . '</h3><p>' . esc_html( elib_t( 'Show the whole library:', 'عرض المكتبة كاملة:' ) ) . ' <code dir="ltr">[osh_easy_library]</code></p>';
    echo '<p>' . esc_html( elib_t( 'Pro: Show a specific folder and its descendants (replace books with its actual slug):', 'في Pro: عرض مجلد محدد وفروعه (استبدل books بمُعرّف المجلد الحقيقي):' ) ) . ' <code dir="ltr">[osh_easy_library folder="books"]</code></p>';
    echo '<p class="description">' . esc_html( elib_t( 'In Pro an invalid folder slug displays a message. In Free scoped shortcodes display the combined public library.', 'في Pro تظهر رسالة عند إدخال معرّف مجلد غير صحيح. في Free تعرض الرموز المخصصة المكتبة العامة كاملة.' ) ) . '</p></section>';
    echo '<section class="elib-help-card" id="elib-help-sidebar"><h2>' . esc_html( elib_t( 'Sidebar settings', 'إعدادات القائمة الجانبية' ) ) . '</h2>';
    echo '<p>' . esc_html( elib_t( 'In Settings → Article sidebar, all folders are available in Free. Pro can show only the current top-level folder; on independent library pages the tree is scoped to the current library.', 'في الإعدادات ← القائمة الجانبية للمقالات، تعرض Free جميع المجلدات. تتيح Pro حصرها بالمجلد الرئيسي الحالي، وتقتصر شجرة المكتبة المستقلة على المكتبة الحالية.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'The current article is highlighted, and its folder path opens automatically. On small screens, visitors can expand the navigation.', 'يُميَّز المقال الحالي وتُفتح المجلدات المؤدية إليه تلقائيًا. وفي الهاتف يستطيع الزائر فتح القائمة وإغلاقها.' ) ) . '</p></section>';
    echo '<section class="elib-help-card" id="elib-help-appearance"><h2>' . esc_html( elib_t( 'Colors and appearance', 'الألوان والمظهر' ) ) . '</h2>';
    echo '<p>' . esc_html( elib_t( 'Open OSH Easy Library → Settings → Appearance to choose a built-in palette (custom colors are available in Pro). The preview updates as you make changes. Click Save appearance to apply them to the library only; your WordPress theme and other pages are unaffected.', 'افتح OSH Easy Library ← الإعدادات ← المظهر لاختيار مجموعة ألوان جاهزة (تتوفر الألوان المخصصة في Pro). تتغير المعاينة أثناء الاختيار. اضغط «حفظ المظهر» لتطبيق الألوان على المكتبة فقط، دون التأثير على قالب ووردبريس أو بقية الصفحات.' ) ) . '</p></section>';
    echo '<section class="elib-help-card" id="elib-help-listening"><h2>' . esc_html( elib_t( 'Listening and multilingual SEO', 'الاستماع وSEO متعدد اللغات' ) ) . '</h2>';
    echo '<h3>' . esc_html( elib_t( 'Interface and article languages', 'لغات الواجهة والمقالات' ) ) . '</h3>';
    echo '<p>' . esc_html( elib_t( 'The admin interface supports English and Arabic. The visitor interface supports nine languages (Arabic, English, Dutch, German, Urdu, Turkish, Spanish, French and Russian), with English as default. The interface setting does not translate articles or change their text direction; each tab uses its own content language.', 'لوحة الإدارة بالإنجليزية أو العربية. واجهة الزوار متاحة بتسع لغات: العربية والإنجليزية والهولندية والألمانية والأردية والتركية والإسبانية والفرنسية والروسية، والإنجليزية افتراضيًا. هذا الإعداد لا يترجم المقالات ولا يغيّر اتجاه نصها؛ فلكل تبويب لغته الخاصة.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'For multilingual SEO, provide a unique language code and actual content for each language tab. Optionally enter a translated SEO title and description. Empty language tabs and repeated language codes are not linked in alternate-language tags.', 'لتحسين SEO متعدد اللغات، اكتب رمز لغة فريدًا ومحتوى فعليًا لكل تبويب لغوي. يمكنك إضافة عنوان ووصف SEO بلغته. لا تُربط التبويبات الفارغة أو رموز اللغات المتكررة في وسوم اللغات البديلة.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'Enable or disable Pro article listening under Settings → Appearance. Listening uses voices available on the visitor’s device, and may not work equally well in every browser or language.', 'فعّل أو عطّل الاستماع من الإعدادات ← المظهر. يستخدم الاستماع أصوات جهاز الزائر وقد تختلف جودته وإمكانياته بحسب المتصفح واللغة.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'For translated versions, use Multilingual tabs with language codes. Each language version has its own URL, canonical metadata and hreflang links. A separate XML sitemap lists the language URLs. Verify it and test indexing using Search Console.', 'للنسخ المترجمة استخدم تبويبات «لغات متعددة» وحدد رموز اللغات. تمتلك كل نسخة رابطًا مستقلًا وبيانات canonical وروابط hreflang. تعرض خريطة XML منفصلة روابط اللغات. تحقق منها ومن الفهرسة باستخدام Search Console.' ) ) . '</p>';
    if ( function_exists( 'elib_language_sitemap_url' ) ) {
        echo '<p><a href="' . esc_url( elib_language_sitemap_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Open language sitemap', 'فتح خريطة مواقع اللغات' ) ) . '</a></p>';
    }
    echo '</section>';
    echo '<section class="elib-help-card"><h2>' . esc_html( elib_t( 'Article links and search', 'روابط المقالات والبحث' ) ) . '</h2>';
    echo '<p>' . esc_html( elib_t( 'Under Settings, choose a published main library page. The library appears on it automatically, or use a shortcode to place the library on any page. You can choose the shared article URL prefix in Settings, and each article has a URL name field in its editor.', 'اختر صفحة المكتبة الرئيسية من الإعدادات؛ ستظهر المكتبة فيها تلقائيًا، ويمكنك أيضًا استخدام رمز قصير لعرضها في أي صفحة. ويمكن تغيير بادئة روابط المقالات من الإعدادات واسم رابط كل مقال من صفحة تحريره.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'Changing existing URLs can affect links and search engines. Check the redirect from any old URL. Search supports the whole library, the current folder and the current article when available, including folder descriptions and article tabs.', 'قد يؤثر تغيير الروابط المنشورة في الروابط الخارجية ومحركات البحث؛ تحقق من تحويل الرابط القديم. ويتيح البحث نطاق المكتبة كاملة أو المجلد الحالي أو المقال الحالي عند توفره، بما في ذلك أوصاف المجلدات والتبويبات.' ) ) . '</p></section>';
    echo '<section class="elib-help-card"><h2>' . esc_html( elib_t( 'Article details and listening', 'تفاصيل المقال والاستماع' ) ) . '</h2><p>' . esc_html( elib_t( 'Enter an optional author or source below each tab editor. It appears only on that tab. Assign tags using the Tags box; clicking a tag opens matching library articles. In Settings → Appearance, choose whether tags and estimated reading time appear. Reading time is approximate and calculated separately for each tab. With an active Pro license, the Listen button opens a compact player with play/pause, position, speed and close controls. Closing stops playback. Available voices depend on the browser and device.', 'أدخل اسم الكاتب أو المصدر اختياريًا أسفل محرر كل تبويب، ليظهر في هذا التبويب فقط. أضف الوسوم من مربع الوسوم؛ يؤدي الضغط على وسم إلى عرض المقالات المطابقة. من الإعدادات ← المظهر يمكنك إظهار الوسوم ومدة القراءة أو إخفاؤهما. مدة القراءة تقريبية وتحسب لكل تبويب. مع ترخيص Pro فعال، يفتح زر الاستماع مشغلًا صغيرًا للتشغيل والإيقاف المؤقت والموضع والسرعة والإغلاق. الإغلاق يوقف القراءة، والأصوات تعتمد على الجهاز والمتصفح.' ) ) . '</p></section>';
    echo '<section class="elib-help-card" id="elib-help-backup"><h2>' . esc_html( elib_t( 'Backup and recovery', 'النسخ الاحتياطي والاستعادة' ) ) . '</h2>';
    echo '<p>' . esc_html( elib_t( 'Under OSH Easy Library → Backup & Restore, download a portable copy of library articles, tabs, folders, order and appearance. When ZIP support is available, choose Include images to include local upload images. A JSON-only backup cannot include image files.', 'من OSH Easy Library ← النسخ الاحتياطي والاستعادة يمكنك تنزيل نسخة من المقالات والتبويبات والمجلدات والترتيب والمظهر. عند توفر ZIP يمكنك تضمين صور الموقع. نسخة JSON وحدها لا تتضمن ملفات الصور.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'Choose whether to include local images and analyze library contents. After analysis, the plugin recommends one ZIP or numbered ZIP parts based on size and hosting resources. Confirm to create the backup; download every part if multiple files are required. To restore, choose one file or multiple files. Select multiple numbered parts together or in batches; they upload sequentially. If files are missing or invalid, verify and restore, then review the warning and explicitly choose whether to recover available verified data. Published and scheduled articles recovered directly are saved as drafts for review. Progressive multipart backup capacity depends on host resources. Legacy single-file limits remain. Keep a full database and uploads backup.', 'اختر تضمين الصور المحلية أو عدمه ثم حلّل محتويات المكتبة. بعد التحليل تختار الإضافة ملف ZIP واحدًا أو أجزاء مرقمة بحسب الحجم وموارد الاستضافة. أكد إنشاء النسخة ونزّل جميع الأجزاء إن لزم. للاستعادة اختر ملفًا واحدًا أو عدة ملفات. يمكنك تحديد الأجزاء معًا أو على دفعات، وتُرفع بالتتابع. إذا فُقدت ملفات أو تلفت، اضغط التحقق والاستعادة وراجع التحذير ثم اختر صراحة استرداد البيانات السليمة المتاحة. تُحفظ المقالات المنشورة والمجدولة المستردة مباشرة كمسودات للمراجعة. تعتمد سعة النسخ التدريجية متعددة الأجزاء على موارد الاستضافة. تبقى حدود النسخ القديمة ذات الملف الواحد سارية. احتفظ بنسخة كاملة من قاعدة البيانات والوسائط.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'New multipart exports replicate the manifest in the other parts when space permits, and always in part 002 if there is another part. If the first part is missing, start with a part containing recovery.json and use partial recovery. A valid manifest is still required; older sets without a redundant copy require the original first part. Do not edit the ZIP contents.', 'تتضمن النسخ الجديدة نسخًا مكررة من الفهرس في الأجزاء الأخرى عندما يسمح الحجم بذلك، ودائمًا في الجزء الثاني إن وجد. إذا فُقد الجزء الأول، ابدأ بجزء يتضمن recovery.json واستخدم الاسترداد الجزئي. يلزم فهرس سليم؛ النسخ القديمة التي لا تحتوي على نسخة مكررة تحتاج إلى الجزء الأول الأصلي. لا تعدّل محتويات ZIP.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'Keep the page open during export or restore. Leaving interrupts further batches; resume from the last safe checkpoint when available. Ready exports show their creation date and are retained for 3 days after creation or the last download request. Start a new backup to clear the previous temporary copy. Save all files locally first.', 'أبقِ الصفحة مفتوحة أثناء النسخ أو الاستعادة. تتوقف الدفعات التالية عند المغادرة ويمكن الاستكمال من آخر نقطة آمنة إن أمكن. يظهر تاريخ إنشاء النسخ الجاهزة وتُحفظ لمدة 3 أيام من الإنشاء أو آخر طلب تنزيل. اختر إنشاء نسخة جديدة لمسح النسخة المؤقتة السابقة. احفظ جميع الملفات على جهازك أولًا.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'Import is deliberately available only into an empty OSH Easy Library and does not overwrite existing articles. Test restoration on a staging site first. Keep a separate full-site backup including your WordPress database and uploads.', 'الاستعادة متاحة عمدًا لمكتبة فارغة فقط ولا تستبدل المقالات الموجودة. اختبر الاستعادة على موقع تجريبي أولًا. احتفظ بنسخة كاملة منفصلة لقاعدة بيانات ووردبريس وملفات الوسائط.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'WordPress revisions can restore previous article text and tab versions (WordPress 6.4 or newer). Deactivating OSH Easy Library does not remove its data.', 'يمكن لمراجعات ووردبريس استعادة النصوص والتبويبات السابقة (ووردبريس 6.4 فأحدث). تعطيل OSH Easy Library لا يحذف بياناتها.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'If a restore stops, open Backup & Restore. A recorded rollback is available only if the journal is complete and no creation step is uncertain. Do not edit imported items or reuse their images before rollback. When recovery is not available, restore a known-good full-site backup.', 'إذا توقفت الاستعادة، افتح النسخ الاحتياطي والاستعادة. يتوفر التراجع عن العناصر المسجلة فقط إذا كان السجل مكتملًا ولا توجد خطوة إنشاء غير مؤكدة. لا تعدّل العناصر المستعادة ولا تستخدم صورها في مواضع أخرى قبل التراجع. إذا لم يتوفر الاسترداد، استعد نسخة كاملة سليمة من الموقع.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'The editor saves a private recovery draft of the tabs and summary about every 30 seconds when changes are detected. The recovery status above the tabs and near Publish shows whether a draft has been saved. If available, load the draft from the editor, review it and save manually. Recovery drafts are not published or included in portable backups. New local images referenced in tabs and new featured images must not exceed 5 MB; previously saved images are not removed.', 'يحفظ المحرر مسودة استرداد خاصة للتبويبات والوصف كل نحو 30 ثانية عند اكتشاف تغييرات. تظهر حالة الحفظ أعلى التبويبات وبجوار زر النشر أو التحديث. إذا توفرت مسودة، حمّلها من المحرر وراجعها ثم احفظ يدويًا. لا تُنشر مسودات الاسترداد ولا تُضمّن في النسخ المحمولة. يجب ألا تتجاوز الصور المحلية الجديدة في التبويبات والصور البارزة الجديدة 5 ميغابايت؛ لا تُحذف الصور المحفوظة سابقًا.' ) ) . '</p>';
    echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=elib_article&page=elib-backup' ) ) . '">' . esc_html( elib_t( 'Open Backup & Restore', 'فتح النسخ الاحتياطي والاستعادة' ) ) . '</a></p></section>';
    echo '<section id="elib-help-analytics" class="elib-help-card"><h2>' . esc_html( elib_t( 'Analytics (Pro)', 'الإحصائيات والتحليلات (Pro)' ) ) . '</h2><p>' . esc_html( elib_t( 'Enable local analytics under Settings → Analytics. Reports count public content views from that point onward, not unique visitors or completed reads. Choose a library and period; folder rankings include views along the primary folder path. Download a CSV report when needed. Collection adds requests and database work and may affect busy or resource-limited sites. Disable it at any time by unchecking and saving; previous statistics remain. After changing collection settings, clear cached pages. Full database backups preserve the analytics table; portable library exports do not include it.', 'فعّل الإحصائيات المحلية من الإعدادات ← الإحصائيات والتحليلات. تحتسب التقارير مشاهدات المحتوى العام من وقت التفعيل، لا الزوار الفريدين أو القراءات المكتملة. اختر المكتبة والفترة؛ يشمل ترتيب المجلدات المشاهدات على مسار المجلد الأساسي. يمكنك تنزيل تقرير CSV. يضيف الجمع طلبات للخادم وعمليات على قاعدة البيانات وقد يؤثر على المواقع المزدحمة أو محدودة الموارد. يمكنك إيقافه في أي وقت بإلغاء تحديد الخيار والحفظ مع بقاء الإحصائيات السابقة. امسح ذاكرة الصفحات المؤقتة بعد تغيير إعداد الجمع. تحفظ النسخ الكاملة لقاعدة البيانات جدول الإحصائيات؛ لا تتضمنه صادرات المكتبة المحمولة.' ) ) . '</p></section>';
    echo '<section class="elib-help-card" id="elib-help-licenses"><h2>' . esc_html( elib_t( 'Subscriptions, licenses and additional sites', 'الاشتراكات والتراخيص والمواقع الإضافية' ) ) . '</h2>';
    echo '<p>' . esc_html( elib_t( 'Personal covers one website, Business five and Agency ten. Each licensed website can have unlimited independent libraries. One license key is reused on the websites covered by the same subscription; no separate purchase is needed for each site.', 'يغطي Personal موقعًا واحدًا وBusiness خمسة مواقع وAgency عشرة مواقع. يستطيع كل موقع مرخص إنشاء مكتبات مستقلة غير محدودة. يُستخدم مفتاح الترخيص نفسه على جميع المواقع المشمولة بالاشتراك دون شراء منفصل لكل موقع.' ) ) . '</p>';
    echo '<p>' . esc_html( elib_t( 'Freemius creates a customer account after the first purchase. No separate registration is required. If you have lost your purchase email, recover your license and download link using the purchase email address without signing in. Grant recipients can use the issued key without purchasing.', 'ينشئ Freemius حساب العميل بعد أول عملية شراء. لا يلزم تسجيل مستقل. إذا فقدت رسالة الشراء، استعد الترخيص ورابط التنزيل باستخدام بريد الشراء دون تسجيل الدخول. يمكن لمستفيدي المنح استخدام المفتاح الصادر لهم دون شراء.' ) ) . '</p><p><a href="' . esc_url( elib_license_recovery_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Recover license or download link by email', 'استعادة الترخيص أو رابط التنزيل بالبريد' ) ) . '</a></p>';
    echo '<h3>' . esc_html( elib_t( 'Activate another website', 'تفعيل موقع إضافي' ) ) . '</h3><ol>';
    foreach ( array(
        array('Find your license key in your purchase or grant email, or in Licenses in the Freemius Customer Portal.', 'اعثر على مفتاح الترخيص في رسالة الشراء أو المنحة، أو في قسم Licenses من بوابة عملاء Freemius.'),
        array('On each additional website, open Plugins → Add New, search for OSH Easy Library, then install and activate the free edition from the WordPress directory. If already installed, keep it and its data.', 'في كل موقع إضافي افتح الإضافات ← أضف جديدًا، وابحث عن OSH Easy Library ثم ثبّت وفعّل النسخة المجانية من متجر ووردبريس. إذا كانت مثبتة بالفعل فاحتفظ بها وببياناتها.'),
        array('Open OSH Easy Library → Upgrade & License. Paste the key into the activation field and click Activate license. If Freemius requests email confirmation, follow that message.', 'افتح OSH Easy Library ← الترقية والترخيص. الصق المفتاح في حقل التفعيل واضغط تفعيل الترخيص. إذا طلب Freemius تأكيد البريد، اتبع رسالة التأكيد.'),
        array('If the installed edition is Free, use Download OSH Easy Library Pro on the license page once the key is verified, or download from your Freemius customer portal. Click Open plugin upload, choose the downloaded ZIP, install and activate Pro. If prompted, enter the same key. This is a one-time step per website; future Pro updates are delivered in WordPress. Do not manually delete Free or library data.', 'إذا كانت النسخة المثبتة Free، استخدم تنزيل OSH Easy Library Pro من صفحة الترخيص بعد التحقق من المفتاح، أو نزّلها من بوابة عملاء Freemius. اضغط فتح صفحة رفع الإضافة واختر ملف ZIP الذي نزلته ثم ثبّت Pro وفعّلها. أدخل المفتاح نفسه إذا طُلب منك ذلك. هذه خطوة لمرة واحدة لكل موقع؛ تصل تحديثات Pro لاحقًا داخل ووردبريس. لا تحذف Free أو بيانات المكتبة يدويًا.'),
        array('Repeat on each website within your license quota. The sites are registered automatically with Freemius; you do not need to register domains in advance unless a license firewall restriction has been set.', 'كرّر ذلك على المواقع ضمن حصة ترخيصك. تُسجّل المواقع تلقائيًا لدى Freemius، ولا تحتاج إلى إضافة النطاقات مسبقًا إلا إذا كانت هناك قيود أمان على الترخيص.'),
        array('Use Subscription & License → Manage account and license or the customer portal to check activation counts. Use Sync license if the count or status is not current.', 'استخدم الاشتراك والترخيص ← إدارة الحساب والترخيص أو بوابة العملاء للتحقق من التفعيلات. استخدم مزامنة الترخيص إذا لم تتحدث الحالة أو العدد.')
    ) as $step ) {
        echo '<li>' . esc_html( elib_t( $step[0], $step[1] ) ) . '</li>';
    }
    echo '</ol><h3>' . esc_html( elib_t( 'Move a license or free a site slot', 'نقل الترخيص أو تحرير مكان لموقع آخر' ) ) . '</h3><p>' . esc_html( elib_t( 'On the old site open Manage account and license → Deactivate License. Then activate the same key on the new site. If you cannot access the old site, open Websites (or Sites) in the customer portal, select the website, and deactivate its license there. Deactivation frees a slot; it does not cancel billing or delete library data. Eligible localhost activations do not consume the live-site quota.', 'في الموقع القديم افتح إدارة الحساب والترخيص ← Deactivate License لإلغاء التفعيل، ثم فعّل المفتاح نفسه في الموقع الجديد. إذا تعذر الوصول إلى الموقع القديم، افتح قسم Websites (أو Sites) في بوابة العملاء، واختر الموقع، ثم ألغِ تفعيل ترخيصه من هناك. إلغاء تفعيل الموقع يحرر مكانًا ولا يلغي الاشتراك أو يحذف محتويات المكتبة. بيئات localhost المؤهلة لا تستهلك حصة المواقع الفعلية.' ) ) . '</p>';
    echo '<h3>' . esc_html( elib_t( 'Renewal and expiry', 'التجديد وانتهاء الاشتراك' ) ) . '</h3><p>' . esc_html( elib_t( 'Paid annual subscriptions normally renew automatically. Cancel renewal or update payment details via the customer portal; cancellation of renewal does not itself end the paid term. Freemius sends renewal reminders. After a blocking license expires, the public combined library remains available and Pro settings are retained. Activate a valid license or renew, then sync to restore premium access.', 'تتجدد الاشتراكات السنوية المدفوعة تلقائيًا في الوضع المعتاد. يمكنك إلغاء التجديد أو تعديل الدفع من بوابة العملاء؛ إلغاء التجديد لا ينهي المدة المدفوعة فورًا. يرسل Freemius تذكيرات بالتجديد. بعد انتهاء الترخيص الذي يحظر الميزات، تبقى المكتبة العامة متاحة وتظل إعدادات Pro محفوظة. جدد أو فعّل ترخيصًا صالحًا ثم زامن الترخيص لاستعادة الميزات.' ) ) . '</p>';
    echo '<h3>' . esc_html( elib_t( 'Nonprofit grants', 'منح المؤسسات غير الربحية' ) ) . '</h3><p>' . esc_html( elib_t( 'Eligible nonprofits may apply for a 100% grant for one website. Applications are reviewed individually. The grant remains available while the organization meets the eligibility requirements. No purchase, coupon or payment card is required. After approval, paste the issued key in the activation field. If activation or download is unavailable, ask the issuer for a secure Pro download link.', 'يمكن للمؤسسات غير الربحية المؤهلة تقديم طلب منحة بنسبة 100% لموقع واحد. تُراجع الطلبات فرديًا وتستمر المنحة ما دامت المؤسسة مستوفية لشروط الأهلية. لا يلزم شراء أو قسيمة خصم أو بطاقة دفع. بعد الموافقة الصق مفتاح الترخيص في حقل التفعيل. إذا تعذر التفعيل أو التنزيل، اطلب من الجهة المانحة رابط تنزيل Pro آمنًا.' ) ) . '</p>';
    echo '<p><a href="https://forms.gle/a2bRggKnxKE5M26q9" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Apply for a nonprofit grant', 'طلب منحة للمؤسسات غير الربحية' ) ) . '</a></p>';
    echo '<p><a href="https://customers.freemius.com/" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Open customer portal', 'فتح بوابة العملاء' ) ) . '</a> · <a href="' . esc_url( admin_url( 'edit.php?post_type=elib_article&page=elib-upgrade' ) ) . '">' . esc_html( elib_t( 'Open subscription and license', 'فتح صفحة الاشتراك والترخيص' ) ) . '</a></p></section>';
    echo '<section class="elib-help-card" id="elib-help-faq"><h2>' . esc_html( elib_t( 'Frequently asked questions', 'أسئلة شائعة' ) ) . '</h2>';
    $faq = array(
        array(
            'Do I need Shortcodes Ultimate?',
            'هل أحتاج إلى Shortcodes Ultimate؟',
            'No. OSH Easy Library registers its own shortcode. Paste it directly into a WordPress Shortcode block or editor.',
            'لا. يوفر OSH Easy Library رمزه الخاص؛ الصقه مباشرة في كتلة الرمز القصير أو محرر ووردبريس.'
        ),
        array(
            'Can I create an article without translations?',
            'هل يمكن إنشاء مقال دون ترجمة؟',
            'Yes. Keep one content tab. Add another only when you need it.',
            'نعم. اكتفِ بتبويب محتوى واحد، وأضف تبويبات أخرى عند الحاجة.'
        ),
        array(
            'Are article languages tied to admin language?',
            'هل لغة المقال مرتبطة بلغة الإدارة؟',
            'No. The admin interface language and public interface language are separate from the article language.',
            'لا. لغة الإدارة ولغة واجهة المكتبة مستقلتان عن لغة المقال.'
        ),
        array(
            'Can I restrict a search to the current folder?',
            'هل يمكن حصر البحث في المجلد الحالي؟',
            'Yes. Select the scope beneath the search bar: entire library, current folder, or current article when available.',
            'نعم. اختر نطاق البحث تحت شريط البحث: المكتبة كاملة أو المجلد الحالي أو المقال الحالي عند توفره.'
        )
    );
    foreach ( $faq as $line ) {
        echo '<details class="elib-help-question"><summary>' . esc_html( ( $is_ar ? $line[1] : $line[0] ) ) . '</summary><p>' . esc_html( ( $is_ar ? $line[3] : $line[2] ) ) . '</p></details>';
    }
    echo '</section><p class="description">' . esc_html( elib_t( 'Documentation for OSH Easy Library ', 'تعليمات OSH Easy Library ' ) . ELIB_VERSION ) . '</p></div>';
}
