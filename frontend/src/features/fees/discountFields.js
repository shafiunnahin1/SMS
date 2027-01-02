// The chosen rows as multipart fields waivers[i][...]; a monthly row sends its validity, a one-time / yearly one leaves the period
// to the server (once, or the admission year)
export function discountFields(value) {
  const out = {}
  Object.entries(value).filter(([, r]) => r.on && r.value !== '').forEach(([id, r], i) => {
    out[`waivers[${i}][fee_category_id]`] = id
    out[`waivers[${i}][basis]`] = r.basis
    out[`waivers[${i}][value]`] = r.value
    if (!r.monthly) return
    out[`waivers[${i}][validity]`] = r.validity
    if (r.validity === 'until' && r.valid_until) out[`waivers[${i}][valid_until]`] = r.valid_until
  })
  return out
}
