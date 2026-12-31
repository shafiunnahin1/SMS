/** does a file match an `accept` list? */
export const parts = (accept) => (accept ? accept.split(',').map(s => s.trim().toLowerCase()) : null)
export const fits = (f, types) => !types || types.some(x => (x.startsWith('.') ? f.name.toLowerCase().endsWith(x) : x.endsWith('/*') ? f.type.startsWith(x.slice(0, -1)) : f.type === x))
