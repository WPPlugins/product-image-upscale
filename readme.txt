=== ProductImageUpscale – AI Image Upscaler ===
Contributors: puskalkafle
Tags: image upscaler, woocommerce, product images, media library, bulk image optimizer, ai photo enhancer, woocommerce product photos, increase image resolution
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Upscale product images with AI — now with Auto-Pilot background sync on product save, WooCommerce catalog bulk actions, and multi-language support (English, German, Hebrew). Supports 2x, 4x, and 8x enlargement.

== Description ==

Product Image Upscale connects your WordPress & WooCommerce store to the [productimageupscale.com](https://www.productimageupscale.com) service, letting you upscale images at 2x, 4x, or 8x automatically via Auto-Pilot on product save, directly from the WooCommerce Product Editor, via Global Bulk Actions on your product catalog, or right inside the WordPress Media Library.

Whether you are running a high-volume WooCommerce store or any WordPress site that demands crisp, studio-grade imagery, this plugin automates the visual enhancement process completely.

When images are upscaled, the plugin sends them to the Product Image Upscale AI engine, which restores high-frequency textures, sharpens edges, and eliminates blur without introducing artifacts. For total flexibility, store owners can choose between replacing existing image files or non-destructive Safe Duplication (generating new media attachments while preserving originals).

= Features =

* **Catalog Image Audit & Scanning** — Instant catalog scan in the Bulk Upscale modal and dedicated audit tools that automatically detect low-resolution images across your product catalog on page load.
* **Customizable Resolution Threshold** — Set your custom low-resolution detection threshold (from 500px up to 2048px) in settings to match your store's image standards.
* **Real-Time Live UI Feedback** — Live success badges, real-time progress indicators, and dynamic selection counts in the modal without needing a page refresh.
* **1-Click Restore Original** — Undo an in-place upscale at any time from Media Library, Attachment Edit, or Product Edit using automatically saved original backups.
* **Auto-Pilot Background Sync** — Automatically detect low-resolution product images whenever you publish or update a WooCommerce product, and queue AI upscaling in the background via WooCommerce Action Scheduler.
* **Customizable Auto-Pilot Notifications** — Tailor admin alerts on product save to your preference: *Only when images are queued* (silent on routine edits), *Completely Silent*, or *Always notify*.
* **Smart Low-Res Filtering** — Automatically target images below a customizable threshold (default 1000px, up to 4K) while skipping already high-resolution product photography to save time and API quota.
* **Multi-Language & RTL Ready** — Fully localized into German (de_DE) and Hebrew (he_IL) with complete right-to-left (RTL) interface support.
* **Deep WooCommerce Integration** — Dedicated AI Image Upscaler meta box directly inside the WooCommerce Product Edit screen.
* **Global WooCommerce Products Bulk Action** — Upscale images across multiple selected products from the main Products list with an interactive Obsidian Bulk Upscaler modal.
* **WooCommerce Action Scheduler Support** — Queue large catalog batches to process asynchronously in the background with admin notice feedback.
* **Safe Duplication Mode** — Generate upscaled images as new media attachments without overwriting original files.
* **"Set as Main Product Image" Star Toggle** — Quickly assign an upscaled photo as the product's primary featured image.
* **One-click upscale** — Enhance any image from the Media Library list view, the attachment edit screen, or the product editor.
* **Batch processing** — Upscale all product gallery images at once from the product editor with a live progress bar.
* **Multiple scale factors** — Choose 2x, 4x, or 8x per image or set a store-wide default.
* **Subject-aware processing** — Choose between Standard Product or Model / Portrait modes for specialized e-commerce photography.
* **Automatic thumbnail regeneration** — Replaces or duplicates images and automatically regenerates all required WordPress thumbnail sizes.
* **Status indicators & Low-Res Warning** — Instantly identify low-resolution images based on your custom threshold and track which images are already upscaled.

= Free vs Paid Plans Comparison =

* **Free Evaluation Tier:**
  * 5 free starter credits on initial setup
  * Standard 2x AI resolution upscaling
  * Product Edit and Media Library single-image enhancement
  * Evaluation trial credit requests available for testing large catalogs
  * 30-day temporary image retention (100 MB quota)

* **Starter Plan ($9 / month):**
  * **200 monthly credits** included ($0.045 per high-res image)
  * **2x, 4x, and Ultra-HD 8x enlargement** up to 4K (16 MP) studio output
  * **Auto-Pilot Background Sync** on product save via WooCommerce Action Scheduler
  * **Global WooCommerce Catalog Bulk Actions** (upscale dozens of products at once)
  * **Safe Duplication Mode** & automatic WordPress thumbnail regeneration
  * **Permanent Storage** (500 MB quota) with zero automatic expiration
  * **Full Commercial E-Commerce License** for all upscaled assets

* **Pro Plan ($19 / month):**
  * **2,000 monthly credits** included (less than $0.01 per high-res image)
  * **2x, 4x, and Ultra-HD 8x enlargement** up to 4K (16 MP) studio output
  * **Auto-Pilot Background Sync** on product save via WooCommerce Action Scheduler
  * **Global WooCommerce Catalog Bulk Actions** (high-volume catalog processing)
  * **Safe Duplication Mode** & automatic WordPress thumbnail regeneration
  * **Permanent Storage** (2 GB quota) with zero automatic expiration
  * **Full Commercial E-Commerce License** for all upscaled assets

* **Pay-As-You-Go Non-Expiring Credit Packs (One-Time, No Subscription Required):**
  * **100 Credits Pack ($15 one-time):** $0.15 per credit — never expires across months
  * **500 Credits Pack ($35 one-time · Save 53%):** $0.07 per credit — never expires across months
  * Available directly inside WordPress Settings and the out-of-credits dialog; monthly credits are always spent first.

= How It Works =

1. Install the plugin and enter your API key from [productimageupscale.com](https://www.productimageupscale.com).
2. **Auto-Pilot (Hands-Free):** Enable Auto-Pilot Background Sync in settings. Whenever you create or edit products, low-resolution images are detected and automatically enhanced in the background.
3. **From WooCommerce Product Edit:** Edit any product, scroll down to the "AI Product Image Upscaler" meta box, and upscale individual images or batch process them all at once.
4. **From WooCommerce Products List:** Select multiple products, choose "Upscale Images with AI" from Bulk Actions, review the scanned image breakdown in the modal, and upscale live or queue in the background.
5. **From Catalog Image Audit:** Navigate to **Media > Image Audit** to run a comprehensive catalog health check, instantly inspect image resolutions across all products, and batch queue flagged items.
6. **From the Media Library:** Navigate to Media, click "Upscale" on any image or use Bulk Actions.
7. The plugin sends the image to the API, receives the enhanced version, and depending on your settings, either replaces the original file or safely duplicates it as a new media attachment.

= Third-Party Service =

This plugin relies on the **Product Image Upscale** external service to process images.

When upscaling is performed, the following data is sent to the Product Image Upscale API:

* The public URL or uploaded image file
* Your selected upscale factor (2x, 4x, or 8x)
* Your selected preset mode (Standard Product or Model / Portrait)

Data is sent only when an administrator initiates an upscale or enables the optional Auto-Pilot Background Sync on product save. No data is sent without administrator configuration.

* **Service website:** [https://www.productimageupscale.com](https://www.productimageupscale.com)
* **Terms of Service:** [https://www.productimageupscale.com/terms](https://www.productimageupscale.com/terms)
* **Privacy Policy:** [https://www.productimageupscale.com/privacy](https://www.productimageupscale.com/privacy)

**Requirements:**

* An active account at [productimageupscale.com](https://www.productimageupscale.com)
* A valid API key (available from the Integrations page in your dashboard)

== Installation ==

1. Upload the `product-image-upscale` folder to the `/wp-content/plugins/` directory, or install the plugin through the WordPress Plugins screen.
2. Activate the plugin through the "Plugins" screen in WordPress.
3. Go to **Media > Product Image Upscale** to enter your API key.
4. Start upscaling images from your Media Library or WooCommerce Products.

== Frequently Asked Questions ==

= Where do I get an API key? =

Sign up at [productimageupscale.com](https://www.productimageupscale.com), then visit the Integrations page in your dashboard to generate an API key.

= What image formats are supported? =

JPEG, PNG, and WebP images are supported. Images must be under 50 MB. There is no dimension limit — larger images are automatically resized to the optimal size before upscaling.

= Does upscaling replace the original image? =

You can choose! With Safe Duplication enabled (default), the plugin generates a new enhanced media attachment while preserving your original file intact. If Safe Duplication is turned off, the original file is replaced and all WordPress thumbnails are automatically regenerated.

= Can I upscale multiple products from the WooCommerce Products list? =

Yes! Select the products from the WooCommerce Products list, choose "Upscale Images with AI" from the Bulk Actions menu, and click Apply. An interactive modal will scan all product images and allow you to upscale them live in-browser or queue them in the background via WooCommerce Action Scheduler.

= What upscale factors are available? =

You can upscale images by 2x, 4x, or 8x. For example, a 400x400 image becomes 3200x3200 at 8x.

= What if processing takes a long time? =

The plugin polls the API for up to 90 seconds. If processing takes longer, refresh the page later to check the status. For large product batches, use "Queue in Background" to process via Action Scheduler.

== Screenshots ==

1. Settings page with API key configuration and Auto-Pilot Background Sync settings.
2. Media Library with one-click upscale button and status indicators.
3. Single attachment edit screen with upscale controls in the sidebar.
4. WooCommerce Product Edit screen with AI Product Image Upscaler meta box, image cards, and Safe Duplication toggle.
5. Interactive Bulk Upscale Modal on the WooCommerce Products list view with batch scanning, real-time success badges, and live progress bar.
6. WooCommerce Products list view with 'Upscale Images with AI' bulk action.
7. Auto-Pilot real-time background scheduling notification on product update.
8. WooCommerce Catalog Image Audit dashboard with real-time scan statistics, low-resolution detection, and one-click batch queuing.
9. Bulk Upscale Modal demonstrating real-time UI success badges and automatic catalog scanning.

== Changelog ==

= 1.3.0 =
* Security: Enforced `current_user_can( 'edit_post', $id )` and strict product/attachment binding across upscale, status polling, restore, and background queue AJAX handlers.
* Security: Added `wp_verify_nonce()` verification plus SaaS and checkout host allowlists on `admin_post_checkout` and `ajax_start_checkout`.
* Security: Switched all remote image/account GET calls to `wp_safe_remote_get` and checkout/feedback POST calls to `wp_safe_remote_post`.
* Feature: Added 1-Click Restore Original button in Media Library, Attachment Edit, and Product Edit screens using saved `_prodaiim_original_file` backups (supports restoring both standard and WebP-replaced images).
* Feature: Exposed Pay-As-You-Go non-expiring credit packs (100 Credits for $15, 500 Credits for $35) alongside Starter ($9/mo) and Pro ($19/mo) inside WordPress Settings and the out-of-credits modal.
* Reliability: Replaced destructive queue wiping (`as_unschedule_all_actions`) with a persistent non-destructive pause flag (`prodaiim_queue_paused`) and Pause/Resume Queue controls.
* Reliability: Split per-product Action Scheduler batches into individual per-image jobs (`prodaiim_process_background_image_upscale`) to prevent PHP execution timeouts on large product galleries, while keeping legacy job handlers backwards-compatible.
* Performance: Made full-table `LIKE` post/meta URL scanning opt-in (`prodaiim_deep_url_scan`) and capped query size to protect large WooCommerce stores.
* Fix: Expanded `uninstall.php` to clean all plugin options, transients, scheduled actions, and `_prodaiim_*` post meta across single and Multisite installations, and added full Multisite API key inheritance in admin screens.
* Alignment: Simplified preset modes to Standard Product and Model / Portrait to match the studio backend.

= 1.2.2 =
* UI/UX: Overhauled Settings, Catalog Image Audit, WooCommerce Product Edit meta box, Media Library controls, Bulk Upscaler modal, and Credit Limit dialog to the Studio Editorial + Obsidian design system.
* UI/UX: Replaced indigo gradients, glassmorphism blur, and blue-tinted slate surfaces with crisp white/alabaster surfaces, monochrome ink primary buttons, Surgical Cobalt (#2563EB) accents, and a neutral Obsidian (#0B0B0C) image inspection canvas.
* UI/UX: Enforced tabular-nums typography across dimensions, file sizes, credit balances, percentages, and catalog audit KPI metrics.

= 1.2.1 =
* Feature: Added optional "Convert Upscaled Images to WebP" setting (with server GD/Imagick capability badge) to encode upscaled outputs as lightweight .webp files.
* Feature: Added Replace Mode URL Protection — scans posts, pages, and page builder metadata (such as Elementor) before converting an attachment to .webp in-place, preserving the original file and creating a .webp duplicate + WooCommerce product/variation swap whenever hardcoded URLs are detected.
* Feature: Added Settings -> Old Image Cleanup panel to review preserved files, copy canonical .webp URLs, re-scan post/WooCommerce references, and delete old attachments only after zero active references remain.
* Fix: Resolved format conversion bug where saved temp paths could discard converted image files during in-place replacement or Safe Duplication.
* Fix: Fixed Settings page Account & Subscription Status panel showing "Connect your API Key to view live balance" on normal page loads even when an API key was saved, and added clearer top-up credit balance formatting.
* Security: Enforced administrator permissions and pending-cleanup queue membership validation before removing old cleanup images.

= 1.2.0 =
* Fix: Background jobs now automatically poll and process asynchronous predictions with status "processing" instead of dropping images.
* Fix: Resolved issue where "Queue in Background" button failed to trigger jobs on the Media -> Image Audit screen.
* Fix: Unified low-resolution threshold logic across Catalog Audit, Bulk Modal, Action Scheduler workers, and Auto-Pilot (e.g. 800x400 non-square images).
* Fix: Background queue now strictly respects individual image selections and exclusions made within the bulk upscale modal.
* Fix: Corrected meta key typo in queue count calculation from _prodaiim_upscaled to _prodaiim_is_upscaled.
* Fix: Image Audit table now displays original full-size image filenames instead of intermediate thumbnail filenames.
* Fix: Automatically pause queued background tasks and display dismissible admin notice when account runs out of image credits.
* Fix: Added automatic backup preservation of original file and format conversion (e.g. PNG output for JPEG target) before in-place replacement.
* Security: Replaced URL query parameter API key transmission with secure server-to-server checkout redirection.
* Security: Re-enabled default TLS verification on remote fallback image downloads with developer filter override.
* Extensibility: Added new action and filter hooks: prodaiim_is_low_res, prodaiim_image_upscaled, prodaiim_catalog_audit_query_args, and prodaiim_queue_paused_no_credits.

= 1.1.9 =
* Feature: Added Failed Items Breakdown & Details viewer in Bulk Upscaler with direct product links and exact error messages.
* Feature: Added 1-Click "Retry Failed" button in Bulk Upscaler to effortlessly re-run transient failures without re-scanning.
* Enhancement: Added batch queue deduplication to prevent shared product images from being processed or counted multiple times.
* Enhancement: Added automatic transient retry with exponential backoff on temporary server busy and rate-limit responses.

= 1.1.8 =
* Feature: Added 500px and 600px options to the Low-Resolution Threshold setting for stores with compact product thumbnail requirements.
* Enhancement: Improved threshold validation and sanitization for customized catalog audit scans.

= 1.1.7 =
* Improvement: Streamlined Bulk Upscale Modal when opened from Image Audit — only displays targeted images and hides redundant store-wide statistics.
* Improvement: Replaced ambiguous "all images in each product" scope with an explicit "Selected images only" indicator when targeting checked assets.
* Improvement: Added direct "Manage Subscription & Invoices" link in the plugin settings page for effortless account and billing management.
* Improvement: Added a clickable link to WooCommerce Action Scheduler in background queue notices to easily monitor live processing.
* Improvement: Added persistent background queue status banner on the Image Audit page to show in-progress tasks across page refreshes and prevent accidental double-queueing.
* Improvement: Expanded Catalog Audit scan limit selector (150, 300, 500, or All products) with total store catalog ratio display.
* Fix: Corrected batch upscale progress bar calculation (eliminates the 95% display on completion).
* Fix: Fixed background job notice calculation to report exact queued low-resolution image counts instead of total gallery estimates.
* UI: Renamed completion button from "Reload Page" to "Close & Reload".

= 1.1.6 =
* Fix: Resolved 504 Gateway Time-out when selecting multiple images in the Media Library by replacing the synchronous form submission with an interactive AJAX batch progress modal and WooCommerce Action Scheduler background queueing.
* Feature: In-place file replacement default — upscaling from Image Audit, Media Library, and bulk modals now preserves exact original filenames and URLs by default instead of appending '-upscaled-2x.png'.
* Feature: Added 'Default File Handling Mode' setting under Configuration to choose between in-place file replacement and Safe Duplication.

= 1.1.5 =
* Feature: Full support for the new Starter Plan tier ($9/mo for 200 credits, $0.045/image, and 500 MB permanent storage).
* Feature: Multi-tier account status tracking dynamically displays Free, Starter, or Pro plan status and live credit quotas.
* Feature: 1-click dual-tier checkout options for Starter ($9/mo) and Pro ($19/mo) directly from settings and out-of-credits modals.
* Improvement: Enhanced API balance and quota synchronization to instantly reflect plan changes and top-up balances.

= 1.1.4 =
* Feature: Instant 1-Click Pro Upgrade card ($19/mo, 2,000 credits, 4K upscale, commercial license) directly accessible from plugin settings and credit modals.
* Feature: Live account credit balance meter and subscription status indicator with dynamic color bar.
* Feature: Dual-path conversion flow offering instant Pro activation or customized catalog evaluation trial requests.
* Improvement: Enhanced 402 API credit limit messaging with direct Pro upgrade and trial links.
* Improvement: Automated post-checkout return handshake (?upgraded=1) with instant transient cache clearance for real-time credit provisioning.

= 1.1.3 =
* Fix: Bulletproof Multisite and cross-site media dimension (width x height) and file size resolution across all subsite setups.
* Fix: Resolved "Unknown" dimension display on WooCommerce product edit image cards.
* Fix: Multi-tier metadata detection: image_downsize filter, URL blog ID extraction, switched blog metadata, local disk WP_CONTENT_DIR inspection, and cached fast header lookup.

= 1.1.2 =
* Fix: Enhanced content moderation resilience and timeout handling for high-latency stores.
* Fix: Added server-side image byte streaming fallback for multisite cross-subsite images to prevent external crawler blocking.
* Enhancement: Added client-side concurrency queue (max 2 concurrent) in product editor to prevent rate bursts.
* Enhancement: Improved user-facing messages for transient network verification timeouts.

= 1.1.1 =
* Feature: Full WordPress Multisite & Network Media Library compatibility — resolved issue where products on subsites (e.g. subdirectories/subdomains) referencing media from a central media site or another network site displayed "No product images found" in the AI Product Image Upscaler meta box, Catalog Audit, and Bulk Upscale modal.
* Improvement: Cross-site attachment resolution with automatic blog switching for accurate file retrieval, dimension detection, and media metadata management.
* Improvement: Network-wide API key fallback — automatically inherit the API key configured on the main network site if a subsite has not set one.
* Fix: Fallback to raw _product_image_gallery post meta if WooCommerce product gallery image IDs are temporarily uncached, and fallback to get_post_thumbnail_id() for primary images.
* Improvement: Added clear guidance in the Product Edit meta box empty state prompting users to click "Update" if new images were just added to the product.


= 1.1.0 =
* Feature: Added full support for WooCommerce variable product variation images across the Product Edit meta box, bulk upscaler modal, Action Scheduler background processing, Auto-Pilot, and Catalog Audit.
* Fix: Fixed Safe Duplication re-linking so products, galleries, and variations immediately link to upscaled attachments instead of keeping old low-res images or duplicating entries.
* Fix: Synchronized WooCommerce native form inputs (_thumbnail_id, _product_image_gallery, and variation upload fields) upon upscale completion to prevent changes from reverting on product save.

= 1.0.9 =
* Feature: Added Credit Requests history dashboard card on the Settings page to track recent quota increase requests and status directly in WordPress.
* Improvement: Enhanced credit limit request submission with dynamic API routing and improved network error logging.
* Fix: Connected credit increase requests to the main application API gateway for immediate review and account upgrades.

= 1.0.8 =
* Feature: Configurable low-resolution threshold — adjust the threshold (up to 4K) used to detect low-res images in the catalog audit and Auto-Pilot sync.
* Improvement: Auto-run catalog scan — the image audit now runs automatically on page load, instantly showing which images need upscaling.
* Improvement: Real-time UI success badges and selection count updates in the bulk upscale modal without requiring a page reload.
* Fix: Decoded HTML entities in the resolution delta arrows and product titles for cleaner UI.

= 1.0.7 =
* Feature: Auto-Pilot Background Sync — automatically detect low-resolution product images on save and queue enhancement in the background via Action Scheduler.
* Feature: Auto-Pilot Save Notification controls — customize save alerts with options for "Only when images are queued", "Completely Silent", or "Always notify".
* Improvement: Modernized admin notice banner with pulsing SVG action icons and responsive layout.
* Improvement: Full German (de_DE) and Hebrew (he_IL) localization for all new Auto-Pilot settings and admin notifications.
* Improvement: Updated plugin screenshots and settings dashboard documentation.

= 1.0.6 =
* Feature: Added complete German (de_DE) and Hebrew (he_IL) translations with full RTL layout support.
* Feature: Comprehensive internationalization (i18n) across all admin JavaScript dialogs, bulk upscale modals, and status notices.
* Fix: Resolved persistent "Requesting..." button state bug in Media Library list view, providing instant UI feedback upon completion.
* Fix: Preserved SVG action icons when dynamically updating upscale button state labels.
* Improvement: Dynamic button replacement to "Upscaled" state upon successful enhancement in Media Library without requiring a page refresh.

= 1.0.5 =
* Feature: Global Bulk Upscale action on WooCommerce Products list view with interactive Dark Glassmorphic modal.
* Feature: Automatic product image scanning with low-resolution detection (< 1000px) and already-upscaled indicators.
* Feature: WooCommerce Action Scheduler background queueing support with staggered batch dispatching and admin notice feedback.
* Improvement: Single selection star toggle for setting product primary/featured image.
* Improvement: Safe Duplication mode enhancements with non-destructive gallery preservation.
* Improvement: Added execution time limit protection for long-running batch requests.
* Fix: Prevented card header badge wrapping and cleaned up card visual hierarchy.
* Fix: Synchronized background queue parameters with UI checkbox selections.

= 1.0.4 =
* Feature: Added dedicated AI Product Image Upscaler meta box to the WooCommerce Product Edit screen.
* Feature: View all product primary and gallery images with dimensions, file sizes, and low-resolution (< 1000px) alerts.
* Feature: Safe Duplication mode — upscaled images can be generated as new media attachments without overwriting original files.
* Feature: "Set as Main Product Image" toggle to automatically update the product's featured image upon upscale.
* Feature: Batch processing directly inside the WooCommerce product editor with live progress indicator.
* Improvement: Conditional WooCommerce loading ensures complete backward compatibility for non-WooCommerce WordPress sites.

= 1.0.3 =
* Fix: Added format validation to prevent upscaling unsupported GIF images.
* Improvement: Displays a clear "GIF not supported" badge in the WordPress Media Library list and meta box.
* Fix: Automatically skips GIF images during bulk upscale operations.

= 1.0.2 =
* Improvement: Images are now uploaded directly to the upscaling service instead of being fetched by URL. This fixes failed upscales on sites whose firewall or CDN (e.g. Cloudflare bot protection) blocks external servers from downloading images.
* Improvement: Clearer error message when a site's firewall blocks the image download.

= 1.0.1 =
* Fix: Removed 1600px dimension limit constraint for upscaling.

= 1.0.0 =
* Initial release.
* One-click and bulk upscaling from the Media Library.
* Configurable upscale factor (2x, 4x, 8x).
* Material-aware texture selection for product photography.
* Automatic file replacement with thumbnail regeneration.

== Upgrade Notice ==

= 1.3.0 =
Major security, reliability, and UX upgrade: adds per-object permission checks and nonce-protected checkout redirects, 1-click Restore Original from backups, non-destructive Queue Pause/Resume, per-image Action Scheduler jobs, opt-in deep URL scanning, full Multisite key inheritance, and non-expiring credit packs ($15 / $35) right in WordPress.

= 1.2.2 =
Studio Editorial + Obsidian UI/UX overhaul across Settings, Catalog Image Audit, Product Edit meta box, and Bulk Upscaler modals for clearer product color judgment and typography.

= 1.2.1 =
Adds optional WebP output conversion with hardcoded URL protection for posts and Elementor, an Old Image Cleanup workflow in Settings, reliable format conversion during replacement/duplication, and fixes live credit balance display in Settings.

= 1.2.0 =
Recommended upgrade: includes background polling for async processing, modal selection fixes, low-res threshold consistency, secure checkout flows, and original file preservation.

= 1.1.9 =
Adds Failed Items breakdown with direct product links and failure reasons, 1-click retry button for batch upscaling, and automatic queue deduplication for shared product images.

= 1.1.8 =
Adds 500px and 600px low-resolution threshold options in Settings for finer catalog audit control.

= 1.1.7 =
Improves Bulk Upscale Modal clarity for specific image selections, adds direct subscription management links, introduces persistent background queue monitoring on Image Audit, fixes progress bar math, and enables catalog audit scanning beyond 150 products. Highly recommended for all WooCommerce store owners.

= 1.1.6 =
Fixes Media Library bulk upscale 504 Gateway Timeouts via real-time batch queueing, and ensures upscaling preserves exact original filenames by default. Highly recommended for all users.

= 1.1.5 =
Adds full support for the new Starter Plan tier ($9/mo for 200 credits), dynamic multi-tier subscription status tracking, and 1-click checkout options. Recommended for all WooCommerce store owners.

= 1.1.4 =
Adds live credit balance monitoring, 1-click Pro plan upgrade integration ($19/mo for 2,000 monthly credits), and enhanced evaluation request workflows. Highly recommended for all WooCommerce store owners.

= 1.1.1 =
Full WordPress Multisite and Network Media Library support, automatic cross-site attachment resolution for subsites, and network-wide API key inheritance.


= 1.1.0 =
Adds full support for WooCommerce variable product variation images and fixes Safe Duplication linking across products, galleries, and variations. Highly recommended for all WooCommerce store owners.

= 1.0.9 =
Adds a credit requests history viewer in the settings page and improves connectivity with the credit request system. Recommended for all users.

= 1.0.8 =
Adds a customizable low-resolution threshold, auto-running catalog scans, and real-time success badges in the bulk upscale modal. Recommended for all users.

= 1.0.7 =
Adds Auto-Pilot Background Sync for automated product image enhancement on save, customizable notification preferences, and updated multi-language translations. Highly recommended for all WooCommerce store owners.

= 1.0.6 =
Adds German and Hebrew translations, complete JavaScript modal localization, and fixes Media Library button state handling. Recommended for all users.

= 1.0.5 =
Adds Global WooCommerce Bulk Upscale modal, Action Scheduler background queueing, and enhanced Safe Duplication. Highly recommended for all WooCommerce store owners.

= 1.0.4 =
Adds WooCommerce Product Edit meta box, non-destructive image duplication, and batch product image upscaling. Recommended for all users.

= 1.0.3 =
Prevents attempting to upscale unsupported GIF files and displays clear status indicators in the Media Library. Recommended for all users.

= 1.0.2 =
Fixes failed upscales on sites behind Cloudflare or other firewalls — images are now uploaded directly instead of fetched by URL. Recommended for all users.

= 1.0.0 =
Initial release.
