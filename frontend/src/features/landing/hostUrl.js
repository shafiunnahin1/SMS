// D251: an institution's own address on this platform (same protocol and port as the current page)
export function hostUrl(host, path = '') {
  const { protocol, port } = window.location
  return `${protocol}//${host}${port ? `:${port}` : ''}${path}`
}
