// D354 PHOTO.1: where a photo sits in the positioner's square stage, and where it is drawn in the saved square.
export const STAGE = 256
export const OUT = 512
export const MIN_ZOOM = 0.5   // below 1 the whole photo fits inside, with a white edge (owner 2026-12-19: zoom out too)

/** where the picture sits in the stage: its scale and top-left corner. A picture larger than the stage always covers it; a smaller
 *  one (zoomed out) stays inside it. */
export function placement(w, h, zoom, x, y, stage = STAGE) {
  const scale = Math.max(stage / w, stage / h) * zoom
  const dw = w * scale; const dh = h * scale
  const clamp = (v, size) => (size >= stage ? Math.min(0, Math.max(stage - size, v)) : Math.max(0, Math.min(stage - size, v)))
  const left = clamp((stage - dw) / 2 + x, dw); const top = clamp((stage - dh) / 2 + y, dh)
  return { scale, left, top, width: dw, height: dh, x: left - (stage - dw) / 2, y: top - (stage - dh) / 2 }
}

/** where the picture is drawn in the saved square: [left, top, width, height] */
export function rectOf(p, out = OUT, stage = STAGE) { const k = out / stage; return [p.left * k + 0, p.top * k + 0, p.width * k, p.height * k] }
