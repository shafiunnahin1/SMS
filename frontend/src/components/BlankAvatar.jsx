// D286 (1): the picture on a card without a photo - a plain silhouette for the given gender (male / female), a neutral one when unknown.
// Colours come from the theme (currentColor on a muted surface), never a fixed colour.
export default function BlankAvatar({ gender = null, className = 'h-20 w-20', label = '' }) {
  const kind = gender === 'male' || gender === 'female' ? gender : 'neutral'
  return (
    <span className={`inline-flex items-center justify-center rounded-full bg-surface-muted text-content-muted overflow-hidden ${className}`}
      role="img" aria-label={label} data-blank-avatar={kind}>
      <svg viewBox="0 0 64 64" className="h-full w-full" aria-hidden="true">
        {kind === 'female' && <path fill="currentColor" opacity="0.35" d="M14 40c0-17 6-28 18-28s18 11 18 28c0 4-2 7-5 8H19c-3-1-5-4-5-8z" />}
        {kind === 'male' && <path fill="currentColor" opacity="0.35" d="M19 24c0-8 6-13 13-13s13 5 13 13v3H19z" />}
        <circle cx="32" cy="27" r="11" fill="currentColor" opacity="0.7" />
        <path fill="currentColor" opacity="0.7" d="M10 62c1-12 10-19 22-19s21 7 22 19z" />
      </svg>
    </span>
  )
}
