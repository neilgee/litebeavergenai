# LiteBeaverGenAI

Generate and edit images with Gemini directly in Beaver Builder Photo Module and Background Images. Preview variations, save the ones you want to the WordPress Media Library, and apply an image without leaving the editor.

## Requirements

- WordPress 6.6 or later
- PHP 7.4 or later
- Beaver Builder
- A Google AI Studio API key from a project with Gemini image generation access

Beaver Builder AI is optional. LiteBeaverGenAI uses its own Google API key.

## Installation

1. In WordPress, go to **Plugins → Add Plugin → Upload Plugin** and upload the LiteBeaverGenAI ZIP. Activate the plugin.
2. Go to **Settings → LiteBeaverGenAI** and save your Google AI Studio API key. You can also supply the key through the `LITEBEAVERGENAI_GEMINI_API_KEY` constant in `wp-config.php`.
3. Open the Beaver Builder editor.

## Generate or edit an image

| Where | How to start |
| --- | --- |
| Photo module or classic photo background | Open the Media Library photo field and click **Generate with AI**. |
| Multiple Backgrounds | Open a **Photo** layer, choose **Media Library**, and click **Generate with AI**. |

When the field or layer already contains a Media Library image, the plugin sends it as a reference. Describe what to change. **Match current image** is the default aspect ratio for edits. Reference images must be PNG, JPEG, or WebP, no larger than 8 MB, and stored in the site's WordPress uploads directory.

Choose an aspect ratio and click **Generate**. To keep variations for later, tick **Save to Media Library** on each one you want and click **Save selected**. To save and apply a single result immediately, click **Save & use image**. Save the module or row and publish the page to make the change live.

### Screenshots

| Photo module | Edit an existing photo |
| --- | --- |
| ![Generate with AI below the Media Library image in the Photo module](docs/screenshots/photo-module.png) | ![Describe the changes and Match current image controls in the Photo module](docs/screenshots/edit-current-image.png) |

**Multiple Backgrounds photo layer**

![Floating Photo layer palette showing Generate with AI in a row with Multiple Backgrounds selected](docs/screenshots/multiple-backgrounds.png)

## Choose a Gemini model

Go to **Settings → LiteBeaverGenAI → Image model**. The saved choice applies to new generations and edits across the site.

| Model | Estimated output per 1K image |
| --- | ---: |
| **Nano Banana 2** (Gemini 3.1 Flash Image, default) | US$0.067 |
| **Nano Banana 2.1** | US$0.0336 |
| **Nano Banana Pro** (Gemini 3 Pro Image) | US$0.134 |

Input charges for prompts and reference images are separate. Access depends on the Google project associated with your existing API key. See [Google’s Gemini API pricing](https://ai.google.dev/gemini-api/docs/pricing).

## Save generated images as WebP

Enable **Save generated images as WebP** under **Settings → LiteBeaverGenAI**. It’s off by default and applies to new generated images saved to the Media Library. If conversion fails, the original format is saved. For conversion of regular WordPress uploads, use [LiteWebP](https://github.com/neilgee/litewebp/releases/latest).

## Updates

Install the [0.1.18 ZIP or a newer release ZIP](https://github.com/neilgee/litebeavergenai/releases/latest) manually once. When upgrading in WordPress, select **Replace current with uploaded** to retain your settings.

After that, newer published GitHub releases appear under **Dashboard → Updates**. WordPress sends the plugin version to GitHub during update checks. The Gemini API key authenticates Google requests only.

For install scripts, use the [latest ZIP with a stable filename](https://github.com/neilgee/litebeavergenai/releases/latest/download/litebeavergenai.zip).

<!-- Release packaging: attach the same ZIP as litebeavergenai.zip for scripts and litebeavergenai-<version>.zip for the WordPress updater. -->

## Google billing and data

When you click **Generate**, WordPress sends the prompt and any reference image to Google's Gemini API. The API key stays on the server and authenticates the request. Users who can edit the page and upload media can generate images using the configured Google project.

The plugin requests one 1K image per generation using the selected Gemini model. Google bills generation even if you leave the preview unsaved. Unsaved previews expire after two hours.

[Gemini API](https://ai.google.dev/gemini-api) · [Gemini API terms](https://ai.google.dev/gemini-api/terms) · [Google Privacy Policy](https://policies.google.com/privacy)

## Compatibility and plugin removal

The editor controls depend on Beaver Builder’s photo fields and picker, so check image selection and applying a generated image on staging after a Beaver Builder update.

Generated images are standard WordPress attachments. Deactivating or deleting LiteBeaverGenAI leaves saved images in the Media Library and published images in place. Deleting the plugin removes the API key saved in its settings. If you set the key in `wp-config.php`, remove it there separately.

## Version and license

Current source version **0.1.18**. See [the WordPress readme](readme.txt) for the full changelog.

GPL-2.0-or-later.
