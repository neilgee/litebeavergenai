=== LiteBeaverGenAI ===
Requires at least: 6.6
Requires PHP: 7.4
Stable tag: 0.1.18
License: GPL-2.0-or-later

Generate images from the native Beaver Builder editor and save them in the WordPress Media Library.

LiteBeaverGenAI uses Beaver Builder and its own Google AI Studio key. Beaver Builder AI is optional.

== Installation ==
1. Upload the ZIP from Plugins > Add Plugin > Upload Plugin, then activate LiteBeaverGenAI.
2. Go to Settings > LiteBeaverGenAI and save a Google AI Studio API key from a project with Gemini image generation access. Alternatively define LITEBEAVERGENAI_GEMINI_API_KEY in wp-config.php.
3. Open the Beaver Builder editor.

== Using the plugin ==
* Enable Save generated images as WebP in Settings > LiteBeaverGenAI to convert new generated images when saving them to the Media Library. This option is off by default. If the server cannot encode WebP, the original format is saved. For regular WordPress uploads, use [LiteWebP](https://github.com/neilgee/litewebp/releases/latest).
* Native Photo module and classic background photos: open a Media Library photo field. Select Generate with AI, describe the image, choose a ratio and click Generate. Tick Save to Media Library on each version you want to keep and click Save selected. Alternatively click Save & use image to save and apply one version in a single action. Save the module or row and publish normally.
* Multiple Backgrounds: add or open a Photo layer. Click Media Library, Select Image or Replace to open the picker. Generate with AI uses the photo in the current layer as a reference. Click Save & use image to save the generated photo to the Media Library and apply it directly to the layer. Save the Beaver Builder settings and publish normally.
* In native photo fields, Generate with AI automatically sends the current Media Library attachment to Google as a reference when the field has an image. Match current image is the default aspect-ratio option for edits. References must be locally stored PNG, JPEG or WebP files up to 8 MB.
* Unsaved previews are held in the open settings panel and expire after two hours. Generation is billed by Google even if you leave a version unsaved.
* The key stays on the server. Users who can edit the open page and upload media can generate images using the site's Google project. The plugin requests one 1K image at a time. Nano Banana 2 (Gemini 3.1 Flash Image) is the default. Choose Nano Banana 2.1 or Nano Banana Pro (Gemini 3 Pro Image) under Settings > LiteBeaverGenAI if your project has access to it.
* Generated images are standard WordPress attachments. Deactivating or uninstalling the plugin leaves those attachments and saved Beaver Builder layouts in place. Uninstall removes the stored API key from the current site.

The editor integration depends on Beaver Builder's rendered field markup. Verify it on a staging site before deploying it to other sites.

== Updates ==
Install 0.1.18 or later manually once. WordPress then checks GitHub for published LiteBeaverGenAI releases and lists newer versions under Dashboard > Updates. GitHub receives the update request and plugin version. The Gemini API key is used only for Google requests.

== External service ==
When you click Generate, WordPress sends your prompt and, for an edit, the selected reference image to Google's Gemini API. The API key authenticates the request. Reference images must be within this site's local WordPress uploads directory. Saving a preview to the Media Library is handled by WordPress.

See the [Gemini API](https://ai.google.dev/gemini-api), [Gemini API terms](https://ai.google.dev/gemini-api/terms), and [Google Privacy Policy](https://policies.google.com/privacy).

== Changelog ==
= 0.1.18 =
* Show verified GitHub release ZIPs in WordPress plugin updates.

= 0.1.17 =
* Add Nano Banana 2.1 as an optional image model.

= 0.1.16 =
* Use Google's Nano Banana names in the image model dropdown.

= 0.1.15 =
* Add a choice between Gemini 3.1 Flash Image and Gemini 3 Pro Image, with Flash as the default.
* Show estimated 1K output pricing in settings.

= 0.1.14 =
* Add an optional WebP output setting for newly saved generated images.
* Link to LiteWebP for regular WordPress uploads.

= 0.1.13 =
* Use unlabeled move and resize grips with accessible names.

= 0.1.12 =
* Add a drag bar and a dedicated resize grip to the floating Photo layer panel.
* Keep the panel open while dragging or resizing.

= 0.1.11 =
* Widen the floating photo layer panel and add a resize grip.
* Set the Generate with AI icon to #00f.

= 0.1.10 =
* Open the Media Library from the Photo layer and allow a generated image to be applied directly.
* Set the Generate with AI icon to blue.

= 0.1.9 =
* Place the Multiple Backgrounds AI controls below the native media picker.
* Use the active photo layer's Media Library attachment as the reference for edits.

= 0.1.8 =
* Require POST requests with a verified nonce and the appropriate WordPress permissions.
* Limit reference images to accessible attachments in the local uploads directory and validate the image bytes.
* Use safe HTTP requests to Gemini and serialize overlapping generation and duplicate saves.
* Document which data is sent to Gemini when generating an image.

= 0.1.7 =
* Move the AI sparkle icon after the Generate with AI label and reduce the spacing.

= 0.1.6 =
* Add the AI sparkle icon to the Generate with AI button.

= 0.1.5 =
* Disable Use image for the attachment already selected in a native photo field.

= 0.1.4 =
* Automatically use the current native photo as the reference for an edit.
* Save and apply a generated version in a single action.

= 0.1.3 =
* Keep the native Photo module visible while applying a saved image.
* Reuse the same uploader’s saved attachment when generated image bytes are identical.

= 0.1.2 =
* Show saved images in the editor's existing Media Library picker without reloading the page.
