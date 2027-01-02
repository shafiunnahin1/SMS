import { Check } from 'lucide-react'

const calm = () => !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

// the button comes a little towards a mouse (never a finger); the place is measured without the shift itself
const pull = (max) => ({
  onPointerEnter: (e) => { e.currentTarget.pullBox = e.pointerType === 'mouse' && !calm() ? e.currentTarget.getBoundingClientRect() : null },
  onPointerMove: (e) => {
    const el = e.currentTarget, b = el.pullBox
    if (!b) return
    const at = (v, from, size) => Math.max(-1, Math.min(1, (v - from) / size * 2 - 1))
    el.style.transform = `translate(${at(e.clientX, b.left, b.width) * max}px, ${at(e.clientY, b.top, b.height) * max * 0.6}px)`
  },
  onPointerLeave: (e) => { e.currentTarget.pullBox = null; e.currentTarget.style.transform = '' },
})

// D396 LBTN.1: the one button of the SN-LMS landing page (look: theme/landing.css). `as` is a button, a link or a router Link;
// `beam` adds the turning light and the pull.
export default function LandingButton({ as: Tag = 'button', kind = '', size = '', beam = false, sweep = false, className = '', wrapClass = '', children, ...props }) {
  const btn = (
    <Tag {...(Tag === 'button' ? { type: 'button' } : {})} className={`lnd-btn ${kind && `lnd-${kind}`} ${size && `lnd-${size}`} ${sweep ? 'lnd-sweep' : ''} ${beam ? '' : wrapClass} ${className}`} {...props}>
      <i className="lnd-face" aria-hidden="true" /><b className="lnd-in">{children}</b>
    </Tag>
  )
  if (!beam) return btn
  return <span className={`lnd-beam ${size === 'lg' ? 'lnd-beam-lg' : ''} ${wrapClass}`} {...pull(size === 'lg' ? 10 : 6)}><span className="lnd-ring" aria-hidden="true" />{btn}</span>
}

// the submit button of the signup form: idle, busy, and done only when the caller says the server accepted it
export function LandingSubmit({ state = 'idle', idle, busy, done, className = '' }) {
  const part = (k, el) => <span aria-hidden={state !== k}>{el}</span>
  return (
    <button type="submit" disabled={state !== 'idle'} aria-busy={state === 'busy' || undefined} data-write="1" data-state={state} className={`lnd-btn lnd-lg lnd-morph ${className}`}>
      <i className="lnd-face" aria-hidden="true" />
      <span className="lnd-in" aria-live="polite">
        {part('idle', idle)}
        {part('busy', <><i className="lnd-spin" />{busy}</>)}
        {part('done', <><Check aria-hidden="true" className="h-5 w-5" />{done}</>)}
      </span>
    </button>
  )
}
