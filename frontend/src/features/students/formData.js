// Multipart body for the student forms (the photo is a file). Booleans travel as 1/0, empty values are left out; a PUT goes as
// POST + _method because PHP reads multipart bodies only on POST. D315 SF.2: an object or a list goes as key[part] / key[0][part].
// `keepEmpty` (an edit): an empty value goes as '' so the server clears it (Laravel turns '' into null).
export function toFormData(values, method = 'post', { keepEmpty = false } = {}) {
  const fd = new FormData()
  const put = (k, v) => {
    if (v === undefined || v === null || v === '') { if (keepEmpty && v !== undefined) fd.append(k, ''); return }
    if (typeof v === 'boolean') fd.append(k, v ? '1' : '0')
    else if (typeof v === 'object' && !(v instanceof Blob)) Object.entries(v).forEach(([p, x]) => put(`${k}[${p}]`, x))
    else fd.append(k, v)
  }
  Object.entries(values).forEach(([k, v]) => put(k, v))
  if (method !== 'post') fd.append('_method', method.toUpperCase())
  return fd
}

export const multipart = { headers: { 'Content-Type': 'multipart/form-data' } }
