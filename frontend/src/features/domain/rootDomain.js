// D270 CDM.2 (docs/modules/custom-domain.md "Frontend"): is the domain a root (apex) domain? A root needs CNAME flattening / ALIAS.
const BD_SUFFIXES = ['com.bd', 'edu.bd', 'org.bd', 'net.bd', 'ac.bd', 'gov.bd', 'info.bd']

// The spec's root rule: www. is never root; a known two-label .bd suffix needs three labels to be a subdomain
export function isRootDomain(domain) {
  const d = String(domain || '').toLowerCase()
  if (d.startsWith('www.')) return false
  const labels = d.split('.').filter(Boolean)
  const suffix = BD_SUFFIXES.some(s => d.endsWith(`.${s}`)) ? 2 : 1
  return labels.length === suffix + 1
}
