// D354 PHOTO.1: where a photo sits in the positioner's square stage and which part of it is cut out.
export const STAGE = 256
export const OUT = 512

/** where the picture sits in the stage: its scale and top-left corner, kept so the circle is always covered */
export function placement(w, h, zoom, x, y, stage = STAGE) {
  const scale = Math.max(stage / w, stage / h) * zoom
  const dw = w * scale; const dh = h * scale
  const clamp = (v, size) => Math.min(0, Math.max(stage - size, v))
  const left = clamp((stage - dw) / 2 + x, dw); const top = clamp((stage - dh) / 2 + y, dh)
  return { scale, left, top, x: left - (stage - dw) / 2, y: top - (stage - dh) / 2 }
}

/** the source square to cut: [sx, sy, size] in the photo's own pixels */
export function cutOf(p, stage = STAGE) { return [-p.left / p.scale + 0, -p.top / p.scale + 0, stage / p.scale] }   // + 0: never -0
