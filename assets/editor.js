(() => {
	'use strict';

	const settings = window.LiteBeaverGenAI;
	const doc = document;
	const photoFieldSelector = '.fl-photo-field.fl-builder-custom-field';
	const layerSelector = '.fl-controls-photo-picker-dialog';
	const editorSelector = '.fl-builder-settings, .fl-builder-settings-fields, .fl-builder-settings-form';
	const fieldControls = new WeakMap();
	const layerControls = new WeakMap();
	const wiredLayerDialogs = new WeakSet();
	let generating = false;

	function element(tag, text, className) {
		const node = doc.createElement(tag);
		if (text) node.textContent = text;
		if (className) node.className = className;
		return node;
	}

	function button(text, className) {
		const control = element('button', text, className || 'lbga-button');
		control.type = 'button';
		return control;
	}

	function builderWindow() {
		const frame = doc.querySelector('#fl-builder-ui-iframe, .fl-builder-ui-iframe');
		const canvas = frame?.contentWindow;
		if (canvas?.FLBuilder && canvas.FLBuilderSettingsConfig) return canvas;
		if (window.FLBuilder && window.FLBuilderSettingsConfig) return window;
		return null;
	}

	function previewPhoto(canvas, form, field, url, attachmentId) {
		const crop = form.querySelector('select[name="crop"]')?.value;
		const nodeId = form.dataset.node;
		if (!nodeId || crop) return;

		const node = canvas.document.querySelector('.fl-module-photo[data-node="' + canvas.CSS.escape(nodeId) + '"]');
		const image = node?.querySelector('img.fl-photo-img');
		if (!image || image.closest('picture')) return;

		const replacement = new canvas.Image();
		replacement.onload = () => {
			const current = field.querySelector('input[type="hidden"]');
			if (!field.isConnected || !image.isConnected || current?.value !== String(attachmentId) ||
				field.querySelector('select')?.value !== url) return;
			image.src = replacement.src;
			image.removeAttribute('srcset');
			image.removeAttribute('sizes');
		};
		replacement.src = url;
	}

	function applyToPhoto(field, attachment) {
		const canvas = builderWindow();
		const id = field.querySelector('input[type="hidden"]');
		const url = field.querySelector('.fl-photo-preview-controls select');
		const preview = field.querySelector('.fl-photo-preview img');
		const builder = canvas?.FLBuilder;
		if (!field.isConnected || !id || !url || !preview || !builder ||
			typeof builder._getPhotoSrc !== 'function' || typeof builder._getPhotoSizeOptions !== 'function' ||
			!canvas.FLBuilderSettingsConfig.attachments) {
			return false;
		}

		const photo = { ...attachment, isAttachment: true };
		canvas.FLBuilderSettingsConfig.attachments[photo.id] = photo;
		id.value = photo.id;
		preview.src = builder._getPhotoSrc(photo);
		field.classList.remove('fl-photo-empty', 'fl-photo-no-attachment');
		field.classList.add('fl-photo-has-attachment');
		const filename = field.querySelector('.fl-photo-preview-filename');
		if (filename) filename.textContent = photo.filename;
		field.querySelector('label.error')?.remove();

		// Update the same ID and image-size fields Beaver Builder submits for a Media Library selection.
		url.innerHTML = builder._getPhotoSizeOptions(photo, photo.url);
		if ([...url.options].some(option => option.value === photo.url)) url.value = photo.url;
		url.style.removeProperty('display');
		const form = field.closest('.fl-builder-photo-settings');
		if (form && id.name === 'photo') {
			// Keep the native settings change, and swap the canvas image only once it loads.
			previewPhoto(canvas, form, field, url.value, photo.id);
		} else {
			canvas.jQuery(url).trigger('change');
		}
		return true;
	}

	async function request(body) {
		body.set('post_id', settings.postId);
		body.set('nonce', settings.nonce);
		const response = await fetch(settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body });
		const result = await response.json().catch(() => null);
		if (!response.ok || !result?.success) {
			throw new Error(result?.data?.message || 'WordPress could not complete the request. Check the site’s upload limit if you were saving an image.');
		}
		return result.data;
	}

	function generate(prompt, ratio, referenceId) {
		return request(new URLSearchParams({
			action: settings.action,
			prompt,
			ratio,
			reference_id: referenceId
		}));
	}

	async function savePreview(preview) {
		const bytes = Uint8Array.from(atob(preview.data), character => character.charCodeAt(0));
		const body = new FormData();
		body.set('action', settings.saveAction);
		body.set('preview_id', preview.previewId);
		body.set('expires', preview.expires);
		body.set('mime', preview.mime);
		body.set('signature', preview.signature);
		body.set('image', new Blob([bytes], { type: preview.mime }), 'preview');
		const photo = await request(body);
		const media = window.wp?.media;
		if (typeof media?.attachment === 'function') {
			const attachment = media.attachment(photo.id);
			attachment.set(attachment.parse({ ...photo }));
			// Notify existing Media Library queries without auto-selecting an upload in an open picker.
			window.wp.Uploader?.queue?.trigger('change', attachment);
		}
		return photo;
	}

	function useImage(context, photo, status) {
		if ((context.field && applyToPhoto(context.field, photo)) || applyToLayer(context.layer, photo)) {
			status.textContent = 'Image selected. Save the Beaver Builder settings to keep it.';
		} else {
			status.textContent = 'Use the Media Library to select ' + photo.filename + '.';
		}
	}

	function createControls(context) {
		const root = element('div', '', 'lbga-controls');
		const toggle = button('Generate with AI', 'lbga-button lbga-generate-toggle');
		const panel = element('div', '', 'lbga-panel');
		const status = element('p', '', 'lbga-status');
		status.setAttribute('role', 'status');
		toggle.setAttribute('aria-expanded', 'false');
		panel.hidden = true;
		root.append(toggle, panel);

		toggle.addEventListener('click', () => {
			panel.hidden = !panel.hidden;
			toggle.setAttribute('aria-expanded', String(!panel.hidden));
			if (!panel.hidden) panel.querySelector('textarea, a')?.focus();
		});

		if (!settings.hasKey) {
			const help = element('p', 'A Google AI Studio key is required.');
			if (settings.settingsUrl) {
				const link = element('a', 'Open LiteBeaverGenAI settings');
				link.href = settings.settingsUrl;
				link.target = '_blank';
				link.rel = 'noopener';
				panel.append(help, link);
			} else {
				panel.append(help);
			}
			return root;
		}

		const promptLabel = element('label', 'Describe the image');
		const prompt = element('textarea');
		prompt.rows = 3;
		prompt.maxLength = 3000;
		promptLabel.append(prompt);

		const ratioLabel = element('label', 'Aspect ratio');
		const ratio = element('select');
		const matchSource = element('option', 'Match current image');
		matchSource.value = 'source';
		ratio.append(matchSource);
		[
			['16:9', 'Wide (16:9)'], ['3:2', 'Landscape (3:2)'], ['4:3', 'Landscape (4:3)'],
			['1:1', 'Square (1:1)'], ['3:4', 'Portrait (3:4)'], ['9:16', 'Tall (9:16)']
		].forEach(([value, label]) => {
			const option = element('option', label);
			option.value = value;
			ratio.append(option);
		});
		const defaultRatio = context.background ? '16:9' : '1:1';
		ratio.value = defaultRatio;
		ratioLabel.append(ratio);

		const photoInput = context.field?.querySelector('input[type="hidden"][name]');
		const sourceInput = photoInput || context.layer?.closest('.fl-controls-series')?.nextElementSibling;
		const layerItem = context.layer?.closest('li[data-id]');
		let referenceId = '';
		function syncReference() {
			const value = layerItem ? layerAttachmentId(sourceInput, layerItem.dataset.id) : photoInput?.value || '';
			const current = /^[1-9][0-9]*$/.test(value) ? value : '';
			matchSource.hidden = !current;
			matchSource.disabled = !current;
			promptLabel.firstChild.textContent = current ? 'Describe the changes' : 'Describe the image';
			if (current !== referenceId) {
				referenceId = current;
				ratio.value = current ? 'source' : defaultRatio;
			}
		}
		toggle.addEventListener('click', syncReference);
		context.layer?.addEventListener('show', syncReference);
		syncReference();

		const submit = button('Generate');
		const result = element('div', '', 'lbga-result');
		const save = button('Save selected');
		const variants = [];
		let saving = false;
		let generatingHere = false;
		save.hidden = true;
		panel.append(promptLabel, ratioLabel, submit, status, result, save);

		function updateControls() {
			const busy = saving || generatingHere;
			const selectedId = referenceId;
			submit.disabled = busy;
			save.hidden = !variants.some(variant => variant.preview);
			save.disabled = busy || !variants.some(variant => variant.preview && variant.checkbox.checked);
			variants.forEach(variant => {
				variant.use.disabled = busy || (variant.photo && String(variant.photo.id) === selectedId);
				variant.checkbox.disabled = busy;
			});
		}
		if (sourceInput) {
			new MutationObserver(() => {
				syncReference();
				updateControls();
			}).observe(sourceInput, { attributeFilter: ['value'] });
		}

		async function saveVariant(variant) {
			const photo = await savePreview(variant.preview);
			variant.image.src = photo.sizes?.medium?.url || photo.url;
			variant.preview = null;
			variant.photo = photo;
			variant.label.remove();
			variant.use.textContent = 'Use image';
			return photo;
		}

		function addPreview(preview) {
			const card = element('div', '', 'lbga-variant');
			const image = element('img');
			image.src = 'data:' + preview.mime + ';base64,' + preview.data;
			image.alt = 'Generated image preview ' + (variants.length + 1);
			const label = element('label', '', 'lbga-check');
			const checkbox = element('input');
			checkbox.type = 'checkbox';
			label.append(checkbox, ' Save to Media Library');
			const use = button('Save & use image');
			card.append(image, label, use);
			result.append(card);

			const variant = { preview, image, label, checkbox, use };
			variants.push(variant);
			checkbox.addEventListener('change', updateControls);
			use.addEventListener('click', async () => {
				if (saving || generatingHere) return;
				saving = true;
				updateControls();
				try {
					if (!variant.photo) status.textContent = 'Saving image…';
					const photo = variant.photo || await saveVariant(variant);
					useImage(context, photo, status);
					syncReference();
				} catch (error) {
					status.textContent = error.message || 'The image could not be saved.';
				} finally {
					saving = false;
					updateControls();
				}
			});
			updateControls();
		}

		save.addEventListener('click', async () => {
			if (saving || generatingHere) return;
			const selected = variants.filter(variant => variant.preview && variant.checkbox.checked);
			if (!selected.length) return;
			saving = true;
			updateControls();
			status.textContent = 'Saving selected images…';
			let saved = 0;
			let errorMessage = '';
			for (const variant of selected) {
				try {
					await saveVariant(variant);
					saved++;
				} catch (error) {
					errorMessage = error.message;
				}
			}
			status.textContent = (saved ? saved + (saved === 1 ? ' image saved. ' : ' images saved. ') : '') + errorMessage;
			saving = false;
			updateControls();
		});

		submit.addEventListener('click', async () => {
			if (saving || generatingHere) return;
			const description = prompt.value.trim();
			if (!description) {
				status.textContent = 'Enter an image description first.';
				prompt.focus();
				return;
			}
			if (generating) {
				status.textContent = 'Wait for the current image request to finish.';
				return;
			}

			syncReference();
			const picker = context.layer && layerPicker(context.layer);
			if (context.layer && !picker) return;
			if (picker && !referenceId && picker.nextElementSibling?.matches('.fl-controls-button')) {
				status.textContent = 'Could not identify this layer’s current image. Select it again in the Media Library before generating.';
				return;
			}
			generating = true;
			generatingHere = true;
			updateControls();
			status.textContent = referenceId ? 'Editing image…' : 'Generating image…';
			try {
				addPreview(await generate(description, ratio.value, referenceId));
				status.textContent = 'Preview ready. Save and use a version, or tick versions to keep in the Media Library.';
			} catch (error) {
				status.textContent = error.message || 'Image generation failed.';
			} finally {
				generating = false;
				generatingHere = false;
				updateControls();
			}
		});
		return root;
	}

	function layerPicker(dialog) {
		return [...dialog.querySelectorAll('button.fl-control.fl-controls-button')]
			.find(control => control.querySelector('svg'));
	}

	function layerPickerProps(picker) {
		if (!picker) return null;
		// Use the mounted Beaver Builder picker callback so React updates the layer and its CSS together.
		const key = Object.keys(picker).find(name => name.startsWith('__reactFiber$'));
		let fiber = picker[key];
		if (!fiber) return null;
		let root = fiber;
		while (root.return) root = root.return;
		if (root.stateNode?.current && root.stateNode.current !== root && fiber.alternate) fiber = fiber.alternate;
		while (fiber) {
			const props = fiber.memoizedProps;
			if (props && 'attachmentId' in props && typeof props.onSelect === 'function' &&
				typeof props.onSizeSelect === 'function' && typeof props.onRemove === 'function') {
				return props;
			}
			fiber = fiber.return;
		}
		return null;
	}

	function applyToLayer(dialog, photo) {
		if (!dialog?.isConnected || !dialog.open || !photo?.id || !photo.url) return false;
		const props = layerPickerProps(layerPicker(dialog));
		if (!props) return false;
		props.onSelect(photo);
		return true;
	}

	function openLayerMedia(dialog, picker) {
		if (!dialog.open || !layerPickerProps(picker) || typeof window.wp?.media !== 'function') return false;
		const shell = element('dialog', '', 'lbga-media-dialog');
		if (typeof shell.showModal !== 'function') return false;
		const frame = window.wp.media({
			title: 'Select Image',
			library: { type: 'image' },
			button: { text: 'Select' },
			multiple: false
		});
		if (!frame?.modal?.options) return false;
		// The layer is already a native modal. Mount the WordPress frame in a second top-layer dialog.
		frame.modal.options.container = shell;
		frame.on('select', () => {
			applyToLayer(dialog, frame.state().get('selection').first()?.toJSON());
		});
		frame.on('close', () => {
			shell.close();
			// WordPress fires select after close, so keep the frame through the current event.
			queueMicrotask(() => {
				frame.remove();
				shell.remove();
			});
		});
		shell.addEventListener('cancel', event => {
			event.preventDefault();
			frame.close();
		});
		doc.body.append(shell);
		shell.showModal();
		frame.open();
		return true;
	}

	function layerAttachmentId(input, layerId) {
		if (!input?.matches('input[type="hidden"][name$="[layers]"]')) return '';
		try {
			const layers = JSON.parse(input.value);
			const state = Array.isArray(layers) && layers.find(layer => String(layer?.id) === layerId)?.state;
			return (state?.sourceType ?? 'media') === 'media' ? String(state?.mediaAttachment?.id || '') : '';
		} catch {
			return '';
		}
	}

	function addPhoto(field) {
		if (fieldControls.has(field) || !field.closest(editorSelector)) return;
		const input = field.querySelector('input[type="hidden"][name]');
		if (!input || !field.querySelector('.fl-photo-preview-controls select')) return;
		const controls = createControls({ field, background: /(?:^bg_|background|parallax|fallback)/i.test(input.name) });
		field.insertAdjacentElement('afterend', controls);
		fieldControls.set(field, controls);
	}

	function positionLayer(dialog, box, dx, dy, resize) {
		const inset = 8;
		const viewport = dialog.ownerDocument.documentElement;
		const clamp = (value, min, max) => Math.min(Math.max(value, min), Math.max(min, max));
		const left = clamp(box.left + (resize ? 0 : dx), inset, viewport.clientWidth - box.width - inset);
		const top = clamp(box.top + (resize ? 0 : dy), inset, viewport.clientHeight - box.height - inset);
		const maxWidth = viewport.clientWidth - left - inset;
		const maxHeight = viewport.clientHeight - top - inset;
		Object.assign(dialog.style, {
			left: left + 'px',
			top: top + 'px',
			right: 'auto',
			bottom: 'auto'
		});
		if (resize) {
			dialog.style.width = clamp(box.width + dx, Math.min(280, maxWidth), maxWidth) + 'px';
			dialog.style.height = clamp(box.height + dy, Math.min(320, maxHeight), maxHeight) + 'px';
		}
	}

	function addLayerHandle(dialog, resize) {
		const handle = button('', resize ? 'lbga-layer-resize' : 'lbga-layer-move');
		handle.setAttribute('aria-label', resize ? 'Resize panel' : 'Move panel');
		let drag;
		handle.addEventListener('pointerdown', event => {
			if (!event.isPrimary || event.button !== 0) return;
			event.preventDefault();
			event.stopPropagation();
			handle.focus({ preventScroll: true });
			drag = { x: event.clientX, y: event.clientY, box: dialog.getBoundingClientRect() };
			handle.setPointerCapture(event.pointerId);
		});
		handle.addEventListener('pointermove', event => {
			if (drag && handle.hasPointerCapture(event.pointerId)) {
				positionLayer(dialog, drag.box, event.clientX - drag.x, event.clientY - drag.y, resize);
			}
		});
		handle.addEventListener('lostpointercapture', () => { drag = null; });
		// Keep the drag's final click out of Beaver Builder's outside-click dismissal.
		handle.addEventListener('click', event => event.stopPropagation());
		handle.addEventListener('keydown', event => {
			const direction = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
			if (!direction) return;
			event.preventDefault();
			event.stopPropagation();
			positionLayer(dialog, dialog.getBoundingClientRect(), direction[0] * 16, direction[1] * 16, resize);
		});
		if (resize) dialog.append(handle);
		else dialog.prepend(handle);
	}

	function addLayer(dialog) {
		if (!wiredLayerDialogs.has(dialog)) {
			wiredLayerDialogs.add(dialog);
			dialog.addEventListener('click', handleLayerPickerClick, true);
			dialog.classList.add('lbga-resizable-layer');
			addLayerHandle(dialog, false);
			addLayerHandle(dialog, true);
			dialog.addEventListener('show', () => {
				// Wait for Beaver Builder's initial placement before fitting the dialog to the viewport.
				requestAnimationFrame(() => {
					if (!dialog.open) return;
					const style = getComputedStyle(dialog);
					positionLayer(dialog, {
						left: parseFloat(style.left) || 0,
						top: parseFloat(style.top) || 0,
						width: dialog.offsetWidth,
						height: dialog.offsetHeight
					}, 0, 0, false);
				});
			});
		}
		for (const tab of dialog.querySelectorAll('.fl-controls-button-group > button')) {
			tab.type = 'button';
		}
		const picker = layerPicker(dialog);
		const existing = layerControls.get(dialog);
		if (existing) existing.hidden = !picker;
		if (!picker) return;
		picker.type = 'button';
		if (existing) return;
		const layerOptions = dialog.querySelector('.fl-controls-grid-table');
		if (!layerOptions) return;
		// Add a separate grid row; the native media control reserves only two fixed-height rows.
		const controls = createControls({ layer: dialog, background: true });
		controls.classList.add('lbga-layer-controls');
		layerOptions.before(controls);
		layerControls.set(dialog, controls);
	}

	function handleLayerPickerClick(event) {
		const control = event.target.closest('button');
		if (!control) return;
		const dialog = event.currentTarget;
		if (control === layerPicker(dialog) && openLayerMedia(dialog, control)) {
			event.preventDefault();
			event.stopPropagation();
		} else if (control.matches('.fl-controls-button-group > button:first-child')) {
			// Give Beaver Builder a render to switch the source before opening its Media Library.
			requestAnimationFrame(() => {
				if (dialog.open) layerPicker(dialog)?.click();
			});
		}
	}

	function scan(node) {
		// Beaver Builder moves settings elements across its same-origin iframe.
		if (node.nodeType !== 1) return;
		if (node.matches(photoFieldSelector)) addPhoto(node);
		node.querySelectorAll(photoFieldSelector).forEach(addPhoto);
		const layer = node.closest(layerSelector);
		if (layer) addLayer(layer);
		node.querySelectorAll(layerSelector).forEach(addLayer);
	}

	function start() {
		scan(doc.body);
		const observer = new MutationObserver(records => {
			for (const record of records) {
				for (const node of record.removedNodes) {
					if (node.nodeType !== 1) continue;
					if (node.matches(photoFieldSelector) && !node.isConnected) fieldControls.get(node)?.remove();
				}
				for (const node of record.addedNodes) scan(node);
				if (record.removedNodes.length) {
					const layer = record.target.closest?.(layerSelector);
					if (layer) addLayer(layer);
				}
			}
		});
		observer.observe(doc.body, { childList: true, subtree: true });
	}

	if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start, { once: true });
	else start();
})();
