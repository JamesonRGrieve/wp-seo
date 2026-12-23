// SPDX-License-Identifier: AGPL-3.0-or-later
/** The button under the address of a picture: choose one from the media library instead of pasting its address. */

interface Library {
	on: (event: 'select', chosen: () => void) => void
	open: () => void
	state: () => { get: (part: 'selection') => { first: () => { get: (part: 'url') => string } } }
}

declare global {
	interface Window {
		wp: { media: (options: { title: string; library: { type: 'image' }; multiple: false }) => Library }
	}
}

// On the whole page: the block editor moves the fields about after they are printed.
document.addEventListener('click', ({ target }) => {
	const button = target instanceof Element ? target.closest<HTMLElement>('[data-wp-seo-picture]') : null
	const field = document.getElementById(button?.dataset.wpSeoPicture ?? '')
	if (button === null || !(field instanceof HTMLInputElement)) {
		return
	}
	const library = window.wp.media({ title: button.textContent, library: { type: 'image' }, multiple: false })
	library.on('select', () => {
		field.value = library.state().get('selection').first().get('url')
		field.dispatchEvent(new Event('change', { bubbles: true }))
		field.focus()
	})
	library.open()
})

export {}
