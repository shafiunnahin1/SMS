import { describe, it, expect, vi } from 'vitest'
import { embeddedFontCss } from '../features/qb/paperImage'

// Owner 2026-12-19: the JPG (receipt, question paper) used another Bangla font than the PDF and print. The SVG the JPG is drawn from
// now carries the project's fonts (tokens.css, D252) as data-URL @font-face rules. Synthetic bytes only.
describe('fonts in the JPG', () => {
  it('embeds SolaimanLipi and Tinos as data URLs, once', async () => {
    const fetch = vi.spyOn(globalThis, 'fetch').mockImplementation(async () => ({ blob: async () => new Blob(['x'], { type: 'font/ttf' }) }))
    const css = await embeddedFontCss()
    expect(css).toContain("font-family:'SolaimanLipi';src:url(data:")
    expect(css).toContain('font-weight:600 900')
    expect(css).toContain('unicode-range:U+0964-0965, U+0980-09FE')
    expect(css).toContain("font-family:'Tinos'")
    expect((css.match(/@font-face/g) ?? []).length).toBe(6)
    expect(fetch).toHaveBeenCalledWith('/fonts/SolaimanLipi.ttf')
    await embeddedFontCss()
    expect(fetch).toHaveBeenCalledTimes(6)   // cached for the page
    fetch.mockRestore()
  })
})
