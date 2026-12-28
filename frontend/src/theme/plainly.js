/** D385 (7): the PDF and JPG of a page never carry the soft look: `copy` reads the computed styles while the panel mark is off. It has to be synchronous, so nothing is drawn in between. */
export function plainly(copy) {
  const root = document.documentElement
  const shell = root.dataset.shell
  delete root.dataset.shell
  try { return copy() } finally { if (shell !== undefined) root.dataset.shell = shell }
}
