// SPDX-License-Identifier: AGPL-3.0-or-later
import { beforeEach, describe, expect, it, vi } from 'vitest'
import '../admin/picture'

const chosen = 'https://example.com/wide.png'
const media = vi.fn<Window['wp']['media']>()

function click(selector: string): void {
	document.querySelector<HTMLElement>(selector)?.click()
}

describe('the button for a picture', () => {
	beforeEach(() => {
		document.body.innerHTML =
			'<input id="logo" value="https://example.com/old.png"><button type="button" data-wp-seo-picture="logo"><b>Choose</b></button>' +
			'<button type="button" id="lost" data-wp-seo-picture="nowhere">Choose</button><p>Text</p>'
		media.mockReset()
		window.wp = { media }
	})

	it('puts the chosen picture in the field and says so', () => {
		let select: () => void = vi.fn()
		const open = vi.fn()
		const changed = vi.fn()
		media.mockReturnValue({
			on: (_event, listener) => {
				select = listener
			},
			open,
			state: () => ({ get: () => ({ first: () => ({ get: () => chosen }) }) }),
		})
		document.body.addEventListener('change', changed)
		click('b')

		expect(media).toHaveBeenCalledWith({ title: 'Choose', library: { type: 'image' }, multiple: false })
		expect(open).toHaveBeenCalledOnce()
		expect(document.querySelector<HTMLInputElement>('#logo')?.value).toBe('https://example.com/old.png')

		select()

		expect(document.querySelector<HTMLInputElement>('#logo')?.value).toBe(chosen)
		expect(document.activeElement?.id).toBe('logo')
		expect(changed).toHaveBeenCalledOnce()
	})

	it('does nothing for a click elsewhere or a field that is gone', () => {
		click('p')
		click('#lost')

		expect(media).not.toHaveBeenCalled()
	})
})
