=== OSH Easy Library – Multilingual Knowledge Base & Tabbed Articles ===
Contributors: oshgroup
Tags: knowledge base, documentation, library, multilingual, tabbed content
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build a multilingual knowledge base with nested folders, tabbed articles and search. Give each translation its own link.

== Description ==

OSH Easy Library turns a WordPress page into a searchable collection of guides, lessons or reference articles. Organize articles in folders and subfolders, then choose the order in which readers see them.

For example, a language school can publish a lesson in Dutch and Arabic under one article. Readers can switch languages using tabs or follow a link directly to the Arabic version. You write the translations and choose the text direction for each tab.

= What you can do for free =

* Create articles and nested folders in one library, with no plugin-imposed limit on their number.
* Arrange content with arrows. Readers can browse folder cards or expand the sidebar tree.
* Publish a single article or add tabs for related topics and translations. Add a short description, an icon, tags or a featured image.
* Give each translation its own URL, with canonical links, alternate-language metadata and a language sitemap.
* Search the library, narrow results to a folder and its subfolders, or jump between highlighted matches in the current article.
* Let readers copy text with a link, print an article and see its estimated reading time.
* Choose a color palette and display settings. Use English or Arabic in the admin area and choose from nine languages for the visitor interface.
* Back up and restore your library, including supported local images when selected. Large backups can be processed in parts.
* Recover saved tab changes from private editor drafts.

= When to use Pro =

If you want separate collections for different audiences, OSH Easy Library Pro lets you create unlimited independent libraries per licensed website. Each library can have its own display settings. You can also limit a shortcode or sidebar to a specific collection.

Pro adds custom color palettes, drag-and-drop ordering, browser-based listening and optional local analytics with CSV reports. All plans include the same features and differ in the number of licensed websites. Freemius distributes Pro as a separate plugin package. Your content and saved settings remain on your site if premium access expires.

== Installation ==

1. In WordPress, open Plugins > Add New, search for OSH Easy Library, install and activate it.
2. Create and publish a WordPress page for your library.
3. In OSH Easy Library > Settings, select the library page and your preferred interface languages.
4. Create folders in OSH Easy Library > Folders, then add and publish articles.
5. Open the selected page to see your library. It appears automatically there.
6. To show the library on another page, add a Shortcode block and enter `[osh_easy_library]`.

For more instructions, open OSH Easy Library > Help.

== Screenshots ==

1. Switch between English, Arabic and Dutch in the same article. The Listen button and focused sidebar shown here are Pro features.
2. Organize an article into sections and browse nested folders in the sidebar. Listening and the focused sidebar are available in Pro.
3. Read an Arabic translation from right to left while keeping the navigation in English. Listening and the focused sidebar are Pro features.
4. Highlight matching words and move between results without leaving the article. Listening and the focused sidebar are Pro features.
5. Browse folder cards, article counts and subfolders with the public interface set to Arabic.
6. Select separate admin and public languages, a library page and an article URL prefix. Limiting the sidebar to one branch requires Pro.
7. Choose from four built-in color palettes. Pro also supports custom colors and saved palettes.
8. Preview reading time, tags, copy and print controls, and the featured image. The listening player requires Pro.
9. Back up your library with local images and restore a single archive or multiple parts into an empty library.
10. Pro: Assign top-level folders to independent libraries, then choose the WordPress pages that display each library.

== Frequently Asked Questions ==

= Can I use the plugin without buying a license? =

Yes. The Free edition does not require purchasing a subscription or connecting a Freemius account to use its basic library features.

= How do I link directly to a translation? =

Choose the Multilingual tab type and enter a different language code for each translation. For example, use `nl` for Dutch and `ar` for Arabic. The article links will end in `/lang/nl/` and `/lang/ar/`. Use general content tabs for related sections that do not need separate language links.

= What if I used the shortcode from an early test version? =

Replace `[easy_library]` with `[osh_easy_library]` in pages and page-builder widgets. Keep any existing attributes. The old shortcode is no longer registered. Your library data and settings are unchanged.

= How do I install Pro with a purchase or grant key? =

1. Open OSH Easy Library > Upgrade & License. If you already have a key, go directly to the license activation field. Otherwise, choose a subscription to purchase Pro.
2. Enter your key and complete email verification if requested.
3. Download Pro from the verified license screen or the link in your purchase email.
4. In WordPress, go to Plugins > Add New > Upload Plugin. Select the Pro ZIP, install it and activate Pro. Enter your key again if prompted.

Keep your library data in place. Freemius delivers future Pro updates through WordPress for eligible licenses.

= How do I recover a purchased license or download link? =

Enter your purchase email on the [Freemius license recovery page](https://dashboard.freemius.com/license-recovery/47680/osh-easy-library/). No sign-in is required. If a grant key fails, contact the organization that issued it.

= Are there nonprofit grants? =

Eligible nonprofit organizations may apply for a 100% grant for one website. Applications are reviewed individually. An approved organization receives a license key and does not need to purchase a subscription or enter payment details. The application link is available under Upgrade & License.

= Can I move my library to another site? =

Use Backup & Restore to create a portable copy of library articles, tabs, folders, ordering, icons and settings. Supported local images are included when selected and ZIP support is available. Remote images are not downloaded. Restore only into an empty OSH Easy Library installation. Review the report and any missing files before completing a partial recovery. Keep the browser page open during processing; do not edit the source or destination library during the operation. Available hosting resources and individual file limits still apply. Keep a separate full WordPress database and files backup; portable library backups do not include WordPress pages, all media, revisions, analytics or private recovery drafts. Test recovery on a staging site first.

= Does the plugin track visitors? =

Optional Pro analytics counts public content views using local daily aggregates, without storing visitor identifiers or IP addresses in the analytics table or setting analytics cookies. It is disabled by default. Collection can add server load; disable it at any time without deleting earlier reports. View counts are not unique visitors or completed reads. Full database backups preserve the analytics table. Clear cached pages after enabling collection.

= Are independent libraries private? =

No. They organize public content and are not an access-control system. Use WordPress visibility and password protection for content that should not be public.

= Is listening available in all languages? =

Pro uses the browser speech synthesis API. Voice availability and quality depend on the visitor's device and browser.

== External services ==

Freemius provides licensing, checkout, account management and premium updates. Account connection and any optional usage data sharing follow the SDK consent flow. Free library content can be used without connecting an account. See https://freemius.com/terms/ and https://freemius.com/privacy/ . SDK source: https://github.com/Freemius/wordpress-sdk .

The nonprofit application link opens a Google Forms page when selected. The plugin does not automatically submit site data through this link. Google privacy policy: https://policies.google.com/privacy .

Listening uses voices supplied by the visitor's browser or operating system; some voices may rely on the provider's services. OSH Easy Library does not operate a speech server.

== Privacy ==

Library data and editor recovery drafts are stored in the local WordPress database. Temporary backup files are kept outside the public web directory and require authorized access. Completed exports expire after three days from creation or the last validated download request; unfinished exports and staged uploads generally expire after one day of inactivity. Active restore sessions are retained for safe recovery. Cleanup depends on WordPress scheduled tasks and session checks. Keep downloaded backups secure as they may contain private content and article passwords.

== Changelog ==

= 1.0.7 =
* Use the WordPress block-template canvas for public library routes on block themes; preserve classic theme templates.
* Refine the article header, optional description, tab navigation and content separator; update the appearance preview.

= 1.0.6 =
* Escape rendered library interface fragments with context-specific HTML allowlists.
* Register only the prefixed [osh_easy_library] shortcode. Update old shortcode instances manually; saved library data is unchanged.

= 1.0.5 =
* Validate opaque license keys without changing their characters, using the SDK request reader.
* Clarify exact-path validation for private multipart backup storage.
* Provide edition-specific readme titles for Freemius deployment.

= 1.0.4 =
* Fix license activation AJAX URL when the form action field shadows the DOM action property.
* Display non-sensitive activation request diagnostic codes.

= 1.0.3 =
* Add a direct license key field and authenticated activation bridge; keep purchase and recovery paths separate.

= 1.0.2 =
* Clarify first-purchase account creation and add product-specific license recovery.
* Improve private multipart upload path validation and preview icon escaping.

= 1.0.1 =
* New OSH Easy Library name and clearer Free and Pro interfaces.
* Preserve legacy shortcodes and library data.
* Harden imported settings and private backup uploads.

= 1.0.0 =
* Initial public release of OSH Easy Library Free and Pro.
* Organize multilingual articles, nested folders, tabs and searchable content.
* Includes manual ordering, customizable presentation, SEO metadata, reading time, copying and printing.
* Portable backups with progressive processing, multipart restoration, partial recovery and integrity checks.
* Private editor recovery drafts for saved tab changes.
* Pro adds independent libraries, scoped views, custom palettes, drag-and-drop ordering, listening and optional local analytics.
* Freemius integration for premium licensing, upgrades and account management.
