// D296 (4): one way to name a section everywhere - 'Class — Group — Section', leaving out what is missing.
// The server sends `label` on batch lists; older shapes fall back to the parts.
export function batchLabel(b, { withProgram = true } = {}) {
  if (!b) return ''
  if (withProgram && b.label) return b.label
  const parts = [withProgram ? b.program?.name : null, b.group?.name, b.name]
  return parts.filter(p => p != null && String(p).trim() !== '').join(' — ')
}
