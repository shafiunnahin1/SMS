import { useEffect, useRef, useState } from 'react'

const NEAR = 300   // pixels before the box comes on the screen

// D370 WEBD.8: a box of the glossy home page that shows a page of another site (the institution's Facebook page, Google's map) in a frame.
// Opening the home page asks that site for nothing, however tall the screen is: the frame comes by itself, once, when the visitor scrolls near
// the box. No script of theirs runs here, and they learn this website's address only, never the page's path. Nobody can tell for certain that
// a frame of another site stayed empty, so the line under the box always names the button that opens it there.
// `address(width, height)` gives the frame's address for the box as it stands at that moment; `size` holds the box's height classes.
export default function NearFrame({ name, address, title, hint, icon, size, className = '' }) {
  const box = useRef(null)
  const [src, setSrc] = useState(null)
  const [there, setThere] = useState(false)   // the other site has answered: the sign behind it goes, it would show through
  useEffect(() => {
    if (src) return undefined
    const el = box.current   // held here: a last scroll can still come when the visitor has just left the page
    const look = () => {
      const { top, bottom } = el.getBoundingClientRect()
      if (top < window.innerHeight + NEAR && bottom > -NEAR) setSrc(address(el.clientWidth, el.clientHeight))
    }
    if (window.scrollY > 0) look()   // a page opened again where the visitor had left it
    window.addEventListener('scroll', look, { passive: true })
    return () => window.removeEventListener('scroll', look)
  }, [src, address])
  return (
    <figure className={`flex min-w-0 flex-col gap-2 ${className}`}>
      <div ref={box} className={`g-frame relative overflow-hidden rounded-[26px] lg:h-auto lg:flex-1 ${size}`} data-testid={`glossy-${name}-box`}>
        {!there && <span className="absolute inset-0 flex items-center justify-center text-4xl font-extrabold" aria-hidden="true">{icon}</span>}
        {src && <iframe src={src} title={title} onLoad={() => setThere(true)} referrerPolicy="strict-origin-when-cross-origin" allowFullScreen
          className="absolute inset-0 h-full w-full border-0" data-testid={`glossy-${name}-frame`} />}
      </div>
      <figcaption className="g-muted text-center text-xs" data-testid={`glossy-${name}-hint`}>{hint}</figcaption>
    </figure>
  )
}
