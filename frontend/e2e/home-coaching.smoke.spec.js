import { test, expect } from '@playwright/test'
import { login, tenantOf, watchConsole } from './helpers.js'

// D370 WEBD.8 (coaching demo only - its public website is on; playwright.config.js keeps it off the other tenants): the glossy home page asks
// no other site for anything when it opens; Facebook's page and Google's map come by themselves, each when the visitor scrolls near it.
// D371 WEBD.9: the map is asked for the place written in the settings; with that field empty, for the address shown on the page.
// Every other site is a stand-in here: no request leaves the machine. The demo's own design and links are put back at the end.

const FACEBOOK = 'https://www.facebook.com/e2e.fixture.page', MAP = 'https://maps.app.goo.gl/e2eFixture', PLACE = 'E2E Fixture School, Fixture Upazila'

test('WEBD.8 home page: the Facebook page and the map come only when the visitor is near them', async ({ page, browser }, testInfo) => {
  test.setTimeout(90_000)
  const { baseURL } = testInfo.project.use
  const own = new URL(baseURL)
  const visit = async (viewport, path = '/') => {
    const context = await browser.newContext({ baseURL, locale: 'bn-BD', viewport })
    const asked = []                                              // every request to another site: its host, and what it is told about ours
    await context.route(u => u.hostname !== own.hostname, async route => {
      const url = new URL(route.request().url())
      asked.push({ host: url.hostname, url, told: (await route.request().allHeaders()).referer })
      await route.fulfill({ contentType: 'text/html; charset=utf-8', body: `<!doctype html><title>stand-in</title><div style="height:3000px">stand-in for ${url.hostname}</div>` })
    })
    const visitor = await context.newPage()
    const noErrors = watchConsole(visitor)
    await visitor.goto(path)
    await expect(visitor.getByTestId('glossy-home')).toBeVisible({ timeout: 20000 })
    await visitor.waitForLoadState('networkidle')
    // brings the upper edge of a box to `gap` pixels below the lower edge of the screen (minus = on the screen)
    const near = async (id, gap) => { await visitor.getByTestId(id).evaluate((el, g) => window.scrollBy({ top: el.getBoundingClientRect().top - window.innerHeight - g, behavior: 'instant' }), gap); await visitor.waitForTimeout(400) }
    return { visitor, asked, near, noErrors, done: () => context.close() }
  }
  const buttons = async (visitor) => {
    await expect(visitor.getByTestId('glossy-facebook')).toHaveAttribute('href', FACEBOOK)
    await expect(visitor.getByTestId('glossy-map')).toHaveAttribute('href', MAP)
  }

  const noErrors = watchConsole(page)
  await login(page, ...tenantOf(testInfo).admin)
  const field = { design: page.getByTestId('home-design'), facebook: page.locator('[name="contact.facebook_url"]'), map: page.locator('[name="contact.map_url"]'), place: page.locator('[name="contact.map_place"]') }
  const save = async (values) => {
    await page.goto('/admin/settings/website')
    await expect(field.facebook).toBeVisible({ timeout: 20000 })
    const before = { design: await field.design.inputValue(), facebook: await field.facebook.inputValue(), map: await field.map.inputValue(), place: await field.place.inputValue() }
    await field.design.selectOption(values.design)
    await field.facebook.fill(values.facebook)
    await field.map.fill(values.map)
    await field.place.fill(values.place)
    const answer = page.waitForResponse(r => r.request().method() === 'PUT' && r.url().endsWith('/admin/settings/website'))
    await page.locator('[data-testid="website-settings"] button[type="submit"]').click()
    expect((await answer).status()).toBe(200)
    return before
  }
  const before = await save({ design: 'glossy', facebook: FACEBOOK, map: MAP, place: PLACE })
  try {
    await expect(page.getByText('পাবলিক ফেসবুক পেজের নিজের ঠিকানা দিন')).toBeVisible()
    await expect(page.getByTestId('map-place-look')).toHaveAttribute('href', `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(PLACE)}`)

    // a computer
    const pc = await visit({ width: 1366, height: 768 }, '/?from=e2e')
    expect(pc.asked, 'nothing is asked from another site when the page opens').toEqual([])
    await buttons(pc.visitor)
    await pc.near('glossy-facebook-box', 340)
    expect(pc.asked).toEqual([])
    await pc.near('glossy-facebook-box', 260)
    await expect(pc.visitor.getByTestId('glossy-facebook-frame')).toBeVisible()
    await expect(pc.visitor.getByTestId('glossy-map-frame')).toHaveCount(0)
    expect(pc.asked.map(a => a.host)).toEqual(['www.facebook.com'])
    expect(pc.asked[0].url.pathname).toBe('/plugins/page.php')
    expect(Object.fromEntries(pc.asked[0].url.searchParams)).toMatchObject({ href: FACEBOOK, tabs: 'timeline', width: '500' })
    await pc.near('glossy-map-box', -200)
    await expect(pc.visitor.getByTestId('glossy-map-frame')).toBeVisible()
    await pc.near('glossy-facebook-box', -200)                                       // back and forth: each one was asked for once
    await pc.near('glossy-map-box', -200)
    expect(pc.asked.map(a => a.host)).toEqual(['www.facebook.com', 'maps.google.com'])
    for (const a of pc.asked) expect(a.told, 'only the address of the website, never the path').toBe(`${own.origin}/`)
    expect(pc.asked[1].url.searchParams.get('q')).toBe(PLACE)
    const shown = (visitor) => visitor.getByTestId('glossy-location').locator('p')   // the address text beside the map
    const address = await shown(pc.visitor).innerText()
    expect(address.length).toBeGreaterThan(3)
    await expect(pc.visitor.getByTestId('glossy-home')).not.toContainText(PLACE)
    await buttons(pc.visitor)
    pc.noErrors()
    await pc.done()

    // a phone, now with no place written; and a screen so tall that both parts could be on it at once
    await save({ design: 'glossy', facebook: FACEBOOK, map: MAP, place: '' })
    await expect(page.getByTestId('map-place-look')).toHaveCount(0)
    const phone = await visit({ width: 360, height: 740 })
    for (const id of ['glossy-facebook', 'glossy-map']) {
      await phone.near(`${id}-box`, -200)
      await expect(phone.visitor.getByTestId(`${id}-frame`)).toBeVisible()
      const size = await phone.visitor.getByTestId(`${id}-box`).boundingBox()
      expect(size.height, 'lower than the screen, so the page can be scrolled past it').toBeLessThan(740 * 0.8)
      expect(size.width).toBeLessThanOrEqual(360)
    }
    expect(Number(phone.asked[0].url.searchParams.get('width'))).toBeLessThan(340)
    expect(phone.asked[1].url.searchParams.get('q'), 'the address, the same text as before').toBe(address)
    expect(await shown(phone.visitor).innerText()).toBe(address)
    expect(await phone.visitor.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    phone.noErrors()
    await phone.visitor.goto('/privacy')
    await expect(phone.visitor.getByText('আপনার ব্রাউজার সরাসরি Facebook (Meta) ও Google-এর সঙ্গে যোগাযোগ করে')).toBeVisible({ timeout: 20000 })
    await phone.done()
    const tall = await visit({ width: 1366, height: 6000 })
    expect(tall.asked).toEqual([])
    await tall.done()
  } finally {
    await save(before)
  }
  noErrors()
})
