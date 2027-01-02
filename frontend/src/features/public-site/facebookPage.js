// D370 WEBD.8 (4): the Facebook link of the website settings as the address of the page itself, or null when Facebook's page frame cannot
// show it (a group, a share or post link, another site): the home page then keeps the button only. A personal profile has the same kind of
// address as a page, so it cannot be told apart here; the settings page tells the admin that only a public page is shown.
const HOST = /^(?:(?:www|m|web|mbasic|touch|[a-z]{2}-[a-z]{2})\.)?(?:facebook|fb)\.com$/i
const LONG = /^(?:p\/[^/]+-\d+|people\/[^/]+\/\d+|pages\/[^/]+\/\d+|pages\/category\/[^/]+\/[^/]+-\d+)$/i   // /p/Name-123, /people/Name/123, /pages/Name/123
const NOT_A_PAGE = /\.php$|^(?:groups|events|share|sharer|watch|photos?|videos?|reels?|stories|hashtag|search|marketplace|gaming|login|home|pages|people|p)$/i

export function facebookPage(link) {
  let u
  try { u = new URL(link) } catch { return null }
  if (!HOST.test(u.hostname)) return null
  const path = u.pathname.replace(/^\/+|\/+$/g, ''), id = u.searchParams.get('id') ?? ''
  if (path === 'profile.php' && /^\d+$/.test(id)) return `https://www.facebook.com/profile.php?id=${id}`   // a page that has no name in its address yet
  return LONG.test(path) || (/^[^/]+$/.test(path) && !NOT_A_PAGE.test(path)) ? `https://www.facebook.com/${path}` : null
}

/** Facebook's own frame of a page with its newest posts; its widest is 500 px */
export const facebookFrame = (page, width, height) => `https://www.facebook.com/plugins/page.php?${new URLSearchParams({
  href: page, tabs: 'timeline', width: Math.min(500, Math.max(180, width)), height: Math.max(70, height),
  small_header: true, adapt_container_width: true, hide_cover: false, show_facepile: false,
})}`
