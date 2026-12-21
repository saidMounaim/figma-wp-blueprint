{
	const editorSettings = {
		tinymce: { toolbar1: 'bold,italic,link,bullist,numlist,undo,redo' },
		quicktags: true,
	};
	const editors = (root) => root.querySelectorAll('[data-fields-editor]');
	const startEditors = (root) => editors(root).forEach((el) => window.wp.editor.initialize(el.id, editorSettings));
	// TinyMCE loses its iframe when the DOM node moves, so stop it first.
	const stopEditors = (root) => editors(root).forEach((el) => window.wp.editor.remove(el.id));

	let added = 0;

	const addItem = (button) => {
		const group = button.closest('[data-fields-group]');
		const choice = group.querySelector(':scope > [data-fields-choice]');
		const template = [...group.querySelectorAll(':scope > template')].find(
			(el) => !choice || el.dataset.fieldsTemplate === choice.value
		);
		if (!template) return;

		added += 1;
		const html = template.innerHTML.replaceAll(group.dataset.fieldsGroup, `n${Date.now()}${added}`);
		const list = group.querySelector(':scope > [data-fields-list]');
		list.insertAdjacentHTML('beforeend', html);
		startEditors(list.lastElementChild);
		list.lastElementChild.querySelector('summary').focus();
	};

	const changeItem = (button) => {
		const item = button.closest('[data-fields-item]');
		const action = button.dataset.fieldsAction;
		const sibling = action === 'up' ? item.previousElementSibling : item.nextElementSibling;
		if (action !== 'remove' && !sibling) return;

		stopEditors(item);
		if (action === 'remove') {
			item.remove();
			return;
		}
		sibling[action === 'up' ? 'before' : 'after'](item);
		startEditors(item);
		button.focus();
	};

	const setMedia = (media, attachments) => {
		media.querySelector('input').value = attachments.map(({ id }) => id).join(',');
		media.querySelector('[data-fields-preview]').replaceChildren(
			...attachments.map(({ url, sizes, alt }) => {
				const image = document.createElement('img');
				image.src = sizes?.thumbnail?.url ?? url;
				image.alt = alt ?? '';
				return image;
			})
		);
	};

	const pickMedia = (media) => {
		const multiple = media.dataset.fieldsMedia === 'multiple';
		const frame = window.wp.media({ library: { type: 'image' }, multiple: multiple ? 'add' : false });
		frame.on('open', () => {
			const ids = media.querySelector('input').value.split(',').filter(Boolean);
			frame.state().get('selection').add(ids.map((id) => {
				const attachment = window.wp.media.attachment(id);
				attachment.fetch();
				return attachment;
			}));
		});
		frame.on('select', () => setMedia(media, frame.state().get('selection').toJSON()));
		frame.open();
	};

	document.addEventListener('click', ({ target }) => {
		const button = target.closest('button');
		if (!button) return;
		if (button.matches('[data-fields-add]')) addItem(button);
		if (button.matches('[data-fields-action]')) changeItem(button);
		if (button.matches('[data-fields-pick]')) pickMedia(button.closest('[data-fields-media]'));
		if (button.matches('[data-fields-clear]')) setMedia(button.closest('[data-fields-media]'), []);
	});

	window.addEventListener('load', () => startEditors(document));
}
