=== Filigrane – Text & Logo Image Watermark, Originals Untouched ===
Contributors: lukystile
Tags: watermark, image watermark, photo watermark, protect images, copyright
Requires at least: 6.3
Tested up to: 7.2
Stable tag: 1.3.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add a text or logo watermark to your images without changing the originals. Watermarked copies are made on the fly. JPEG, PNG, WebP, AVIF, GIF.

== Description ==

**Filigrane** is an image watermark plugin for WordPress that adds your text or logo watermark to photos. Your original files are **never touched**. Watermarked copies are created the first time an image is requested, stored in a cache, and swapped into your pages at output time.

**[Try the live demo](https://founder.cognitolab.net/filigrane-demo/index.html)**: a real WordPress site in your browser, with a sample gallery and two watermarks already set up. No install needed.

With this design:

* **No "restore" needed.** Originals stay exactly as uploaded, so there is nothing to undo.
* **No quality loss on your originals.** Only the copy is re-encoded, at a quality you choose.
* **Deactivate = instantly clean.** Turn the plugin off and visitors get the untouched images straight away.
* **Works whatever way the image got in.** Because it acts on the URL, it does not matter whether images arrive through the Media Library, an importer, a gallery block or a regenerate-thumbnails run.
* **Modern formats.** JPEG, PNG, WebP, AVIF and (static) GIF.
* **Any language.** Bundled fonts cover Latin, Cyrillic and Greek.

= Features =

* Text watermark and/or logo watermark (up to two layers).
* Live preview rendered by the same engine that creates the real copies.
* Nine-position placement, margin, opacity, rotation.
* Automatic position: the watermark goes to the quietest edge or corner of each image, so it stays readable and off the subject. Worked out on your server, without AI.
* Automatic color: white text on dark areas, black on light ones. For logos, add a dark version and each image gets the one that stands out.
* Text outline and soft shadow.
* Size relative to each image, with minimum and maximum limits.
* Choose which image sizes get a watermark and skip small images.
* "Do not watermark this image" switch on every attachment.
* Text tokens: `{site}`, `{year}`, `{url}`.
* Works with GD or Imagick (chosen automatically); EXIF orientation is respected.
* Site Health checks for the image library, cache folder and delivery.
* Automatic fallback for hosts that do not pass missing image URLs to WordPress.
* Whole-page mode for page builders (Elementor, Divi, Bricks, Beaver Builder), sliders and themes: images anywhere on the page, including lazy-loaded and CSS background images.
* WebP/AVIF plugins (WebP Express, EWWW, ShortPixel, Imagify): their `<picture>` copies are switched to the watermarked image, so nobody gets an unmarked copy.
* Social previews: choose whether Open Graph, Twitter cards and Schema (Yoast, Rank Math, SEOPress, All in One SEO) show the watermarked or the original image.
* Copies made in the background right after each upload, so the first visitor does not wait.
* "Prepare all images" for the whole Media Library, with a progress bar you can stop and resume.
* A Watermark column in the Media Library list (ready, made on first view, set to "Do not watermark") and a "Prepare watermarked copies" bulk action.
* WP-CLI: `wp filigrane cache stats`, `wp filigrane cache purge`, `wp filigrane cache warm --all`.
* Switching from another watermark plugin: Filigrane recognises the settings that several popular watermark plugins leave behind and imports the text, logo, position, opacity and sizes in one click. It can also set the images the old plugin already watermarked to "Do not watermark", so they don't get a second mark.
* Changes to the watermark settings, including switching watermarks on or off, appear in the change timeline of StoreWhy and Sitekeel when you use them.
* A compatibility list on the settings screen for the image, CDN, builder and SEO plugins found on your site.

Need several watermark profiles, unlimited layers, or rules that pick a watermark by post type, category or file type? They are in **[Filigrane Pro](https://cognitolab.net/products/filigrane)**, a separate, optional add-on. Everything described above works fully in the free plugin, with no restrictions or nag screens.

== External services ==

This plugin does not connect to any external service. No data leaves your site. Watermarked copies are stored in `wp-content/uploads/wmguru-cache`.

== Installation ==

1. Upload the `filigrane` folder to `/wp-content/plugins/`, or install it from the WordPress plugin directory.
2. Activate the plugin through the **Plugins** screen.
3. Go to **Media → Filigrane**.
4. Set up your text and/or logo, check the live preview, then tick **Show watermarked images on the front end** and save.

== Frequently Asked Questions ==

= How do I add a watermark to images in WordPress? =

Install Filigrane, go to **Media → Filigrane**, add your text and/or logo, check the live preview, then tick **Show watermarked images on the front end** and save. Existing and new images get the watermark on your pages; the files in your Media Library stay as uploaded.

= How does the automatic position work? =

Filigrane looks at a small greyscale copy of the image and measures how much detail, tone variety and contrast there is under each of the eight edge and corner positions. The watermark goes to the calmest one. The center is never chosen, because the subject is usually there, and two layers are kept apart. It does not recognise faces or objects.

= Does it change my original files? =

No. Originals are never modified or re-encoded. Watermarked copies live in `wp-content/uploads/wmguru-cache` and can be deleted at any time; they are regenerated on demand.

= What happens if I deactivate or uninstall the plugin? =

Deactivating stops the URL swapping at once, so visitors see the originals. Uninstalling also deletes the cache folder. Your settings are kept unless you ticked "Also delete these settings".

= Can someone still get the original image? =

Yes, if they know the original file URL. Filigrane replaces the URLs your site outputs; it does not block direct requests to files in `wp-content/uploads`.

= Are animated GIFs and WebP watermarked? =

Not yet. They are served unchanged.

= It says direct file URLs do not work on my host. =

Some hosts answer 404 for missing image files without asking WordPress. Filigrane detects this and switches to signed query-string URLs automatically. Everything still works.

= Will my page-builder images be watermarked? =

Images output through WordPress image functions and post content always are. For builders that print image URLs from their own data, turn on **Whole-page mode** under Delivery & cache: every image on the page is then watermarked, including lazy-loaded images and CSS background images in inline styles.

= Does it work with WebP Express, EWWW, ShortPixel or Imagify? =

Yes. When those plugins wrap images in a `<picture>` tag with a WebP or AVIF copy, Filigrane points that copy at the watermarked image, so visitors whose browser picks the WebP never get an unmarked file. The settings screen lists the plugins it found and how it works with each.

= Does it work with a CDN? =

A pull CDN (WP Rocket, CDN Enabler, W3 Total Cache, LiteSpeed, Bunny) fetches the watermarked copies from your site like any other file. After changing the watermark, clear the CDN cache too. Jetpack's Site Accelerator fetches images from your Media Library itself and can bypass the watermark; turn off its image option if you see unmarked images.

= Which image do Facebook and other social sites show? =

The watermarked one, by default. Under **Social previews** you can switch Open Graph, Twitter card and Schema images back to the original file, whichever SEO plugin or theme prints them.

= Can I create the watermarked copies in advance? =

Yes. New uploads are prepared in the background a few seconds after upload (you can switch this off under Delivery & cache). For images already in your library, click **Prepare all images**: a progress bar shows how far it got, and you can stop and start again at any time. In the Media Library list view, the Watermark column shows where each image stands, and the bulk action "Prepare watermarked copies" prepares the images you select. On the command line, `wp filigrane cache warm --all` does the whole library and `wp filigrane cache warm 12 34` only the given attachments; `wp filigrane cache stats` and `wp filigrane cache purge` are there too.

= I used another watermark plugin. Can I keep my settings? =

Most likely, yes. Filigrane recognises the saved settings of several popular watermark plugins. When it finds them, it shows a "Moving from another watermark plugin?" box on its settings screen with what it found. **Import these settings** turns them into Filigrane's text and logo layers, image sizes, minimum size and quality. Positions and sizes are converted as closely as possible, so check the live preview afterwards.

Those plugins write the watermark into the image files, so images they already processed would get a second watermark from Filigrane. The import can set them to "Do not watermark". If that plugin kept backups of your originals, you can restore them with its own tool before you deactivate it, then let Filigrane cover them.

= Which image library do I need? =

GD (with FreeType) or Imagick. Imagick keeps colour profiles and metadata of the source; GD drops them. AVIF needs Imagick with AVIF support, or PHP 8.1+ with GD AVIF support.

== Screenshots ==

1. Settings with the live preview. The preview is rendered by the same engine that creates the real copies.
2. Watermarked images on the front end: a logo and a text layer. The originals in the Media Library stay untouched.
3. Text layer: tokens, bundled fonts, automatic color, size relative to each image with min/max limits, nine positions or an automatic one.
4. The "Do not watermark this image" switch on every attachment.
5. The file in the Media Library stays clean; visitors get a watermarked copy.
6. Automatic position and color: each photo gets the mark in its quietest corner, dark on light areas and white on dark ones.

== Third-party resources ==

Bundled fonts: Noto Sans and Noto Serif, © The Noto Project Authors, licensed under the SIL Open Font License 1.1 (see `fonts/OFL.txt`).

== Changelog ==

= 1.3.0 =
* New: automatic position. The watermark goes to the quietest edge or corner of each image, measured on your server without AI.
* New: automatic text color, white on dark areas and black on light ones.
* New: a second logo for light areas, used where it stands out better than the main one.
* New: text outline and soft shadow.
* Fix: on WooCommerce products with many variations, the image of a chosen variation was shown without the watermark.
* Fix: an empty progress bar was shown under "Prepare all images" before it was started.
* Fix: in the Media Library list, file names were squeezed into a very narrow column when other plugins added columns too.
* Watermarks you already set up look the same as before.

= 1.2.0 =
* New: watermarked copies of new uploads are made in the background a few seconds after upload. Can be switched off under Delivery & cache.
* New: "Prepare all images" works through the whole Media Library with a progress bar, newest first, and can be stopped and resumed. It replaces "Prepare the 100 newest images".
* New: Watermark column in the Media Library list view and a "Prepare watermarked copies" bulk action.
* New: import settings from other popular watermark plugins, with the option to set images they already watermarked to "Do not watermark".
* New: watermark setting changes, including switching watermarks on or off, are announced to the shared change timeline used by StoreWhy and Sitekeel.
* For developers: the `wmguru_copy_rendered` action fires when a watermarked copy has been rendered, before it is cached, so an add-on can rewrite it in place.

= 1.1.0 =
* New: Whole-page mode for page builders, sliders and themes, covering lazy-loaded (data-src) and CSS background images.
* New: WebP/AVIF `<picture>` sources from WebP Express, EWWW, ShortPixel and Imagify are switched to the watermarked image.
* New: Social previews setting: watermarked or original image in Open Graph, Twitter cards and Schema.
* New: Warm the cache from the settings screen; WP-CLI commands `wp filigrane cache stats|purge|warm`.
* New: Compatibility list for the image, CDN, builder and SEO plugins active on your site.
* Fix: With query-string URLs (the fallback for hosts that don't pass missing images to WordPress), sub-size image URLs from `wp_get_attachment_image_src()` (featured images, WooCommerce) pointed at the site root and failed to load.
* Fix: Query-string watermark URLs saved in content are turned back into the original when watermarking does not apply.

= 1.0.0 =
* First public release.
