// D258/D259 - the SN-LMS landing page as a walkable 3D campus (Three.js). This file is 3D art: the colours below paint
// bricks, grass, roads and lamps (kept in theme/ with the other colour sources). Every word drawn in the scene arrives in
// `text` from the page's t() strings and is redrawn by setText(); prices and module names arrive in `modules` from
// GET /public/platform. The page owns the HTML (top bar, tour buttons, the screen-reader copy and the plain fallback).
const LAYOUT = [
 {acc: '#f2a33a', bbAt: [9, 13], cta: 1},
 {acc: '#2fb35a', bbAt: [9, -26]},
 {acc: '#e0609f', bbAt: [-27, -16]},
 {acc: '#e6a700', bbAt: [44, 14]},
 {acc: '#9b5de5', at: [34, 3], bbAt: [27, -3], faceLook: 1, look: [34, -25], cta: 1},
 {acc: '#2f8fd8', bbAt: [-38, -2]},
 {acc: '#ef6a4c', bbAt: [-28, 11], pkg: 1},
]
export const PLACE_COUNT = LAYOUT.length
export const PLACE_COLOURS = LAYOUT.map(l => l.acc)

// lib: {T, Sky, EffectComposer, RenderPass, UnrealBloomPass, OutputPass}
// opts: {host, joyEl, knobEl, rooms: [{name, title, sub, items: [[text, free]]}], text, modules: {free: [], paid: []}, onObjective, onNear, onSlow}
// D252: the project's font pair - Tinos (Times New Roman metrics) for Latin and digits, SolaimanLipi for Bangla
const FONT = '"Tinos", "SolaimanLipi", serif'

export function createCampus(lib, opts) {
 const {T, Sky, EffectComposer, RenderPass, UnrealBloomPass, OutputPass, CSS3DRenderer, CSS3DObject} = lib
 const {host, joyEl, knobEl, onObjective, onNear, onSlow} = opts
 let TX = opts.text, MODS = opts.modules
 // every billboard faces the field; the visitor stands on the field side, facing the board
 const ROOMS = LAYOUT.map((l, i) => Object.assign({}, l, opts.rooms[i]))
 ROOMS.forEach(r => { if (r.faceLook) return; const [bx, bz] = r.bbAt, dx = 0 - bx, dz = 1 - bz, d = Math.hypot(dx, dz); r.at = [bx + dx / d * 7.5, bz + dz / d * 7.5] })
 let disposed = false, paused = false, raf = 0
 const offs = []
 const on = (el, ev, fn, o) => { el.addEventListener(ev, fn, o); offs.push(() => el.removeEventListener(ev, fn, o)) }
 const phone = Math.min(host.clientWidth || innerWidth, host.clientHeight || innerHeight) < 700
 const renderer = new T.WebGLRenderer({antialias: !phone, alpha: true, powerPreference: 'high-performance'})
 renderer.setPixelRatio(Math.min(devicePixelRatio, phone ? 1.5 : 1.75))
 renderer.toneMapping = T.ACESFilmicToneMapping; renderer.toneMappingExposure = .72
 renderer.shadowMap.enabled = true; renderer.shadowMap.type = T.PCFSoftShadowMap
 host.appendChild(renderer.domElement)
 const scene = new T.Scene()
 // owner, 2026-12-09: by day (06:00-17:59 on the visitor's clock) no lamp or window is lit; at night they glow softly
 const hr = new Date().getHours(), night = hr < 6 || hr >= 18, glow = night ? .45 : 0
 scene.fog = new T.FogExp2(night ? '#2a2f45' : '#cfe0ee', night ? .008 : .0045)
 const cam = new T.PerspectiveCamera(60, 1, .1, 2000)

 // golden-hour sky and sun
 const sky = new Sky(); sky.scale.setScalar(1000); scene.add(sky)
 const su = sky.material.uniforms; su.turbidity.value = 9; su.rayleigh.value = 2.6; su.mieCoefficient.value = .006; su.mieDirectionalG.value = .86
 const sunDir = new T.Vector3().setFromSphericalCoords(1, T.MathUtils.degToRad(night ? 93 : 55), T.MathUtils.degToRad(215)); su.sunPosition.value.copy(sunDir)
 scene.add(new T.HemisphereLight(night ? '#8090c0' : '#e8f1ff', '#3b3a2a', (night ? .3 : .6) * Math.PI))
 const sun = new T.DirectionalLight(night ? '#9fb2ff' : '#fff1dc', (night ? .5 : 2.4) * Math.PI); sun.castShadow = true
 const sh = sun.shadow; sh.mapSize.set(phone ? 1024 : 2048, phone ? 1024 : 2048); sh.camera.left = sh.camera.bottom = -55; sh.camera.right = sh.camera.top = 55; sh.camera.near = 1; sh.camera.far = 260; sh.bias = -.0004; sh.normalBias = .03
 scene.add(sun, sun.target)

 // procedural textures
 let seed = 11; const rnd = () => (seed = seed * 16807 % 2147483647) / 2147483647
 const cv = (w, h, f) => { const c = document.createElement('canvas'); c.width = w; c.height = h; f(c.getContext('2d'), w, h); return c }
 // canvases that carry words: redrawn when the font arrives or the language changes
 const worded = []
 const cvT = (w, h, f) => { const c = cv(w, h, f); worded.push([c, f]); return c }
 const redrawWords = () => worded.forEach(([c, f]) => { const g = c.getContext('2d'); g.setTransform(1, 0, 0, 1, 0, 0); g.clearRect(0, 0, c.width, c.height); g.textAlign = 'left'; g.textBaseline = 'alphabetic'; f(g, c.width, c.height); if (c._tex) c._tex.needsUpdate = true })
 const texOf = (c, rx = 1, ry = 1) => { const t = new T.CanvasTexture(c); t.colorSpace = T.SRGBColorSpace; c._tex = t; t.wrapS = t.wrapT = T.RepeatWrapping; t.repeat.set(rx, ry); t.anisotropy = 4; return t }
 const noise = (g, w, h, base, n, a) => { g.fillStyle = base; g.fillRect(0, 0, w, h); for (let i = 0; i < n; i++) { g.fillStyle = `rgba(${rnd() > .5 ? '255,255,255' : '0,0,0'},${a * rnd()})`; g.fillRect(rnd() * w, rnd() * h, 2 + rnd() * 3, 2 + rnd() * 3) } }
 const grassT = texOf(cv(256, 256, (g, w, h) => noise(g, w, h, '#5f8a3a', 2600, .12)), 60, 60)
 const fieldT = texOf(cv(256, 256, (g, w, h) => { noise(g, w, h, '#6d9a40', 1800, .1); g.fillStyle = 'rgba(0,0,0,.05)'; g.fillRect(0, 0, w / 2, h) }), 8, 1)
 const asphT = texOf(cv(256, 256, (g, w, h) => noise(g, w, h, '#3a3a3e', 3000, .18)), 40, 2)
 const paveT = texOf(cv(128, 128, (g, w, h) => { noise(g, w, h, '#b9aa92', 600, .12); g.strokeStyle = 'rgba(60,50,40,.35)'; g.lineWidth = 2; for (let i = 0; i <= w; i += 32) { g.beginPath(); g.moveTo(i, 0); g.lineTo(i, h); g.moveTo(0, i); g.lineTo(w, i); g.stroke() } }), 60, 2)
 const brickT = texOf(cv(256, 256, (g, w, h) => { g.fillStyle = '#8f8379'; g.fillRect(0, 0, w, h); for (let y = 0, r = 0; y < h; y += 16, r++) for (let x = (r % 2) * -16; x < w; x += 32) { const v = 150 + rnd() * 40; g.fillStyle = `rgb(${v},${v * .42},${v * .3})`; g.fillRect(x + 1, y + 1, 30, 14) } }), 6, 3)
 // a facade: wall (brick, plaster or glass) with a window grid; lit windows also go into an emissive map
 const facade = (floors, bays, kind) => {
  const W = bays * 64, H = floors * 64, lit = []
  for (let f = 0; f < floors; f++) for (let b = 0; b < bays; b++) lit.push(rnd() < (kind === 'glass' ? .55 : .35))
  const draw = (g, emi) => {
   if (emi) { g.fillStyle = '#000'; g.fillRect(0, 0, W, H) }
   else if (kind === 'brick') { for (let y = 0, r = 0; y < H; y += 8, r++) for (let x = (r % 2) * -8; x < W; x += 16) { const v = 140 + rnd() * 45; g.fillStyle = `rgb(${v},${v * .42},${v * .3})`; g.fillRect(x, y, 15, 7) } }
   else if (kind === 'glass') { const gr = g.createLinearGradient(0, 0, 0, H); gr.addColorStop(0, '#5a7f9c'); gr.addColorStop(1, '#22394d'); g.fillStyle = gr; g.fillRect(0, 0, W, H) }
   else noise(g, W, H, '#e8dcc6', W * H / 60, .08)
   for (let f = 0; f < floors; f++) for (let b = 0; b < bays; b++) {
    const x = b * 64, y = f * 64, on = lit[f * bays + b]
    if (kind === 'glass') { g.fillStyle = emi ? (on ? '#ffcf8a' : '#000') : (on ? '#f7d9a6' : 'rgba(20,35,50,.5)'); g.fillRect(x + 3, y + 6, 58, 50); if (!emi) { g.fillStyle = '#9aa7b2'; g.fillRect(x, y, 64, 4) } continue }
    if (!emi) { g.fillStyle = kind === 'brick' ? '#efe6d6' : '#cdbfa6'; g.fillRect(x + 14, y + 14, 36, 40) }
    g.fillStyle = emi ? (on ? '#ffc477' : '#000') : (on ? '#f9d08c' : '#2a3540'); g.fillRect(x + 17, y + 17, 30, 34)
    if (!emi) { g.fillStyle = 'rgba(0,0,0,.35)'; g.fillRect(x + 31, y + 17, 2, 34); g.fillRect(x + 17, y + 33, 30, 2) }
   }
  }
  return [texOf(cv(W, H, g => draw(g, 0))), texOf(cv(W, H, g => draw(g, 1)))]
 }

 const solids = []
 const std = o => new T.MeshStandardMaterial(Object.assign({roughness: .85, metalness: 0}, o))
 const mats = {}
 const M = c => mats[c] || (mats[c] = std({color: c}))
 const unit = new T.BoxGeometry(1, 1, 1)
 const B = (w, h, d, m, x, y, z, solid, g = scene) => { const o = new T.Mesh(unit, typeof m === 'string' ? M(m) : m); o.scale.set(w, h, d); o.position.set(x, y + h / 2, z); o.castShadow = o.receiveShadow = true; g.add(o); if (solid) solids.push([x - w / 2, x + w / 2, z - d / 2, z + d / 2]); return o }
 const plane = (w, d, mat, x, z, y = 0) => { const p = new T.Mesh(new T.PlaneGeometry(w, d), mat); p.rotation.x = -Math.PI / 2; p.position.set(x, y, z); p.receiveShadow = true; scene.add(p); return p }
 const building = (x1, x2, z1, z2, floors, kind, roof = '#8c8478') => {
  const w = x2 - x1, d = z2 - z1, h = floors * 3.4
  const [fa, fe] = facade(floors, Math.round(w / 4), kind), [sa, se] = facade(floors, Math.round(d / 4), kind)
  const look = {emissive: '#ffffff', emissiveIntensity: 1.6 * glow, roughness: kind === 'glass' ? .25 : .9, metalness: kind === 'glass' ? .3 : 0}
  const fm = std(Object.assign({map: fa, emissiveMap: fe}, look)), sm = std(Object.assign({map: sa, emissiveMap: se}, look)), top = M(roof)
  const o = new T.Mesh(unit, [sm, sm, top, top, fm, fm]); o.scale.set(w, h, d); o.position.set((x1 + x2) / 2, h / 2, (z1 + z2) / 2); o.castShadow = o.receiveShadow = true; scene.add(o)
  solids.push([x1, x2, z1, z2])
  B(w + .4, .9, d + .4, kind === 'glass' ? '#c9ced3' : '#d9cdb8', (x1 + x2) / 2, h, (z1 + z2) / 2)
  for (let f = 1; f < floors; f++) B(w + .3, .25, d + .3, kind === 'brick' ? '#efe6d6' : '#bfb3a0', (x1 + x2) / 2, f * 3.4 - .1, (z1 + z2) / 2)
 }

 // ground, road, footpaths, field
 plane(400, 400, std({map: grassT}), 0, 0, -.01)
 plane(400, 8, std({map: asphT, roughness: .95}), 0, 32)
 for (let x = -190; x < 190; x += 6) B(3, .02, .18, '#e8e2cf', x, .01, 32)
 plane(400, 3.6, std({map: paveT}), 0, 26.3, .02)
 plane(400, 3, std({map: paveT}), 0, 37.6, .02)
 plane(46, 30, std({map: fieldT}), 0, 1, .015)
 const line = (w, d, x, z) => B(w, .02, d, '#f2efe6', x, .02, z)
 line(46, .15, 0, -14); line(46, .15, 0, 16); line(.15, 30, -23, 1); line(.15, 30, 23, 1); line(.15, 30, 0, 1)
 const ring = new T.Mesh(new T.RingGeometry(4, 4.15, 48), M('#f2efe6')); ring.rotation.x = -Math.PI / 2; ring.position.set(0, .03, 1); scene.add(ring)
 for (const sx of [-1, 1]) { B(.15, 2.4, .15, '#f5f5f5', sx * 22.5, 0, -2.6, true); B(.15, 2.4, .15, '#f5f5f5', sx * 22.5, 0, 4.6, true); B(.15, .15, 7.3, '#f5f5f5', sx * 22.5, 2.4, 1) }
 plane(80, 4, std({map: paveT}), 8, -20, .026)

 // boundary wall with gate
 const BR = std({map: brickT})
 for (const [x1, x2] of [[-70, -5], [5, 70]]) B(x2 - x1, 2.2, .5, BR, (x1 + x2) / 2, 0, 24, true)
 B(.5, 2.2, 74, BR, -70, 0, -13, true); B(.5, 2.2, 74, BR, 70, 0, -13, true); B(140, 2.2, .5, BR, 0, 0, -50, true)
 for (const sx of [-1, 1]) { B(1.4, 4.6, 1.4, BR, sx * 5.4, 0, 24, true); B(1.8, .4, 1.8, '#efe6d6', sx * 5.4, 4.6, 24) }
 {
  const gc = cvT(1024, 140, (g, w, h) => { g.fillStyle = '#1d5fa8'; g.fillRect(0, 0, w, h); g.fillStyle = '#ffd23f'; g.fillRect(0, h - 10, w, 10); g.fillStyle = '#fff'; g.font = '700 96px ' + FONT + ''; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(TX.brand, w / 2, h / 2 - 2) })
  const gm = std({map: texOf(gc), emissive: '#ffffff', emissiveMap: texOf(gc), emissiveIntensity: .45 * glow}), gb = M('#1d5fa8')
  const sg = new T.Mesh(unit, [gb, gb, gb, gb, gm, gm]); sg.scale.set(12.2, 1.6, .8); sg.position.set(0, 5.2, 24); sg.castShadow = true; scene.add(sg)
 }

 // buildings: red-brick school, plaster college, glass coaching tower
 // Bangladeshi 6-12 school block: white walls, red pillars and floor bands, arched verandah with railings,
 // grey accent panels, louvred vents, red-tile stair towers at both ends and an arched entrance porch
 {
  const FL = 4, FH = 3.4, X1 = -26, X2 = 26, ZB = -46, ZW = -37, ZF = -34.6, H = FL * FH
  const RED = '#c0392b', WHITE = '#f3efe6', GREY = '#8e979e', TILE = '#b5502f'
  // back wall texture: white plaster, arched door/window openings, dim room light in some
  const bays = 13, bw = (X2 - X1) / bays
  const wallTex = emi => texOf(cv(bays * 64, FL * 64, (g, W, Hh) => {
   if (emi) { g.fillStyle = '#000'; g.fillRect(0, 0, W, Hh) } else noise(g, W, Hh, '#efe9dc', W * Hh / 80, .05)
   for (let f = 0; f < FL; f++) for (let b = 0; b < bays; b++) {
    const x = b * 64, y = f * 64, on = ((f * 7 + b * 3) % 5) === 0
    if (!emi && b % 4 === 1) { g.fillStyle = '#9aa3aa'; g.fillRect(x + 4, y + 4, 56, 58) }
    g.fillStyle = emi ? (on ? '#ffc477' : '#000') : (on ? '#f3cf8e' : '#3b4650')
    g.fillRect(x + 20, y + 26, 24, 36); g.beginPath(); g.arc(x + 32, y + 26, 12, Math.PI, 0); g.fill()
    if (!emi) { g.fillStyle = '#5b3a24'; g.fillRect(x + 22, y + 34, 20, 28) }
   }
  }))
  const wm = std({map: wallTex(0), emissiveMap: wallTex(1), emissive: '#ffffff', emissiveIntensity: 1.4 * glow})
  const core = new T.Mesh(unit, [M(WHITE), M(WHITE), M(WHITE), M(WHITE), wm, M(WHITE)])
  core.scale.set(X2 - X1, H, ZW - ZB); core.position.set(0, H / 2, (ZB + ZW) / 2); core.castShadow = core.receiveShadow = true; scene.add(core)
  solids.push([X1, X2, ZB, ZF])
  const vd = ZF - ZW, vz = (ZW + ZF) / 2
  // floor slabs with red band edge, top parapet
  for (let f = 1; f <= FL; f++) { B(X2 - X1, .28, vd, WHITE, 0, f * FH - .28, vz); B(X2 - X1 + .2, .32, .18, RED, 0, f * FH - .3, ZF) }
  B(X2 - X1 + .3, .9, .25, WHITE, 0, H, ZF); B(X2 - X1 + .3, .12, .3, RED, 0, H + .9, ZF)
  // arched verandah: red pillars, arch heads (white panel with a dark arch cut is approximated by a spandrel strip), grey railings
  const arch = new T.Mesh(new T.TorusGeometry(bw / 2 - .35, .14, 6, 16, Math.PI), M(WHITE))
  for (let b = 0; b <= bays; b++) {
   const x = X1 + b * bw
   B(.45, H, .45, RED, x, 0, ZF - .1)
  }
  for (let f = 0; f < FL; f++) for (let b = 0; b < bays; b++) {
   const cx = X1 + (b + .5) * bw, y0 = f * FH
   B(bw - .45, .5, .2, WHITE, cx, y0 + FH - .8, ZF)
   const a = arch.clone(); a.position.set(cx, y0 + FH - .82, ZF); scene.add(a)
   if (f > 0 || b !== 6) { B(bw - .45, .9, .08, GREY, cx, y0, ZF); for (let k = -2; k <= 2; k++) B(.06, .9, .1, '#ffffff', cx + k * .55, y0, ZF + .02) }
  }
  // end stair towers: louvred vent slats, grey panels, red corners, red-tile hipped roof
  for (const sx of [-1, 1]) {
   const tx = sx * (X2 + 2.4), th = H + 2.6
   B(4.8, th, 9.6, WHITE, tx, 0, -40.8, true)
   for (const cx of [-2.35, 2.35]) B(.3, th, .3, RED, tx + cx, 0, -36.05)
   B(2.4, H - 1.5, .1, GREY, tx, 1.2, -35.98)
   for (let y = 1.4; y < H - .4; y += .45) B(2.2, .08, .2, '#e8e2d4', tx, y, -35.9)
   for (let f = 1; f <= FL; f++) B(4.9, .25, .18, RED, tx, f * FH - .3, -35.95)
   const roof = new T.Mesh(new T.ConeGeometry(4.6, 2.2, 4), std({color: TILE, roughness: .7}))
   roof.rotation.y = Math.PI / 4; roof.scale.set(1.15, 1, 1.6); roof.position.set(tx, th + 1.1, -40.8); roof.castShadow = true; scene.add(roof)
   B(5.6, .3, 10.4, RED, tx, th, -40.8)
  }
  // long red-tile pitched roof strip over the main block
  const ridge = new T.Mesh(new T.CylinderGeometry(1.4, 1.4, X2 - X1, 3), std({color: TILE, roughness: .7}))
  ridge.rotation.z = Math.PI / 2; ridge.scale.set(1, 1, 2.2); ridge.position.set(0, H + 1.1, -41.5); ridge.castShadow = true; scene.add(ridge)
  // entrance porch with gable and name board, centred on the main stair
  const px = X1 + 6.5 * bw
  for (const sx of [-1, 1]) B(.5, 3.2, .5, RED, px + sx * 2.2, 0, -32.2, true)
  B(5.2, .35, 3, WHITE, px, 3.2, -33.2); B(5.4, .15, 3.2, RED, px, 3.55, -33.2)
  const gab = new T.Mesh(new T.CylinderGeometry(1.1, 1.1, 3.2, 3), std({color: TILE, roughness: .7})); gab.rotation.x = Math.PI / 2; gab.rotation.z = Math.PI / 2; gab.scale.set(1, 1, .55); gab.position.set(px, 4.1, -33.2); scene.add(gab)
  const nb = cvT(512, 96, (g, w, h) => { g.fillStyle = '#fff8ea'; g.fillRect(0, 0, w, h); g.fillStyle = '#b02a1e'; g.font = '700 46px ' + FONT + ''; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(TX.schoolName, w / 2, h / 2) })
  const sign = new T.Mesh(new T.PlaneGeometry(4.4, .8), std({map: texOf(nb)})); sign.position.set(px, 2.75, -31.9); scene.add(sign)
  B(1.8, 2.6, .1, '#4a5a66', px, 0, -34.5)
  B(6, .25, 2, '#cfc6b6', px, 0, -32.4)
 }
 // primary school: 2 storeys, red brick-pattern parapet, red pillars, cream verandah walls, grey railings,
 // taller stair tower with a name plaque, flag pole in front
 {
  const X1 = -48, X2 = -32, ZB = -33, ZF = -25, FH = 3.3, H = 2 * FH, RED = '#c8432f', CREAM = '#efd98f'
  const redT = texOf(cv(128, 64, (g, w, h) => { g.fillStyle = '#e9d7c4'; g.fillRect(0, 0, w, h); for (let y = 0, r = 0; y < h; y += 8, r++) for (let x = (r % 2) * -8; x < w; x += 16) { const v = 190 + rnd() * 30; g.fillStyle = `rgb(${v},${v * .3},${v * .22})`; g.fillRect(x, y, 15, 7) } }), 6, 1)
  B(X2 - X1, H, ZF - 2 - ZB, CREAM, (X1 + X2) / 2, 0, (ZB + ZF - 2) / 2, false)
  solids.push([X1, X2 + 3.5, ZB, ZF])
  for (let f = 1; f <= 2; f++) B(X2 - X1, .3, 2, '#f4f1ea', (X1 + X2) / 2, f * FH - .3, ZF - 1)
  B(X2 - X1 + .2, 1.1, .3, std({map: redT}), (X1 + X2) / 2, H, ZF)
  for (let x = X1; x <= X2 + .01; x += 4) B(.45, H + .2, .45, RED, x, 0, ZF)
  for (let x = X1 + 2; x < X2; x += 4) B(.25, H, .25, '#f4f1ea', x, 0, ZF)
  for (let f = 0; f < 2; f++) for (let x = X1 + 1; x < X2; x += 2) { B(1.8, .9, .06, '#9aa2a8', x, f * FH + (f ? 0 : .3), ZF); for (let k = -3; k <= 3; k++) B(.04, .9, .08, '#d9dde0', x + k * .25, f * FH + (f ? 0 : .3), ZF + .02) }
  for (let x = X1 + 1; x < X2; x += 2) for (let f = 0; f < 2; f++) B(1.2, 1.7, .05, '#6b4a2e', x, f * FH + .4, ZF - 1.98)
  B(X2 - X1, .3, 8, '#8d8f8f', (X1 + X2) / 2, 0, (ZB + ZF) / 2)
  // stair tower
  const tx = X2 + 1.8
  B(3.6, H + 1.6, 8, '#f2ece0', tx, 0, ZF - 4)
  for (const cx of [-1.8, 1.8]) B(.45, H + 1.6, .45, RED, tx + cx, 0, ZF)
  B(3.8, 1.4, .3, std({map: redT}), tx, H + .4, ZF)
  const pl = cvT(256, 96, (g, w, h) => { g.fillStyle = '#fbf6ea'; g.fillRect(0, 0, w, h); g.strokeStyle = '#333'; g.lineWidth = 4; g.strokeRect(4, 4, w - 8, h - 8); g.fillStyle = '#222'; g.font = 'bold 26px ' + FONT + ''; g.textAlign = 'center'; g.fillText(TX.primaryName, w / 2, 44); g.font = '18px ' + FONT + ''; g.fillText(TX.primaryEst, w / 2, 76) })
  const plq = new T.Mesh(new T.PlaneGeometry(2.6, 1), std({map: texOf(pl)})); plq.position.set(tx, H + 1.1, ZF + .17); scene.add(plq)
  B(2.4, 2.4, .05, '#3e4a52', tx, 0, ZF + .01)
  for (let i = 0; i < 3; i++) B(3, .18, .5, '#bdb7ab', tx, i * .18, ZF + .3 + (2 - i) * .45)
  // flag
  B(.08, 6, .08, '#dedede', X1 + 4, 0, ZF + 3, true)
  const fl = cv(100, 60, (g, w, h) => { g.fillStyle = '#006a4e'; g.fillRect(0, 0, w, h); g.fillStyle = '#f42a41'; g.beginPath(); g.arc(45, 30, 18, 0, 7); g.fill() })
  const flag = new T.Mesh(new T.PlaneGeometry(1.5, .9), std({map: texOf(fl), side: T.DoubleSide})); flag.position.set(X1 + 4.8, 5.5, ZF + 3); scene.add(flag)
 }
 building(-66, -51, -32, 12, 4, 'plaster', '#9a9284')
 building(50, 66, -22, 10, 6, 'glass', '#5d6670')
 B(14, 2.2, .3, std({color: '#ffd23f', emissive: '#ffb200', emissiveIntensity: .8 * glow}), 58, 15, -22.2)
 B(.12, 9, .12, '#d8d8d8', -8, 0, -30, true)
 // notice board: on two posts with a small tin roof, a header and printed notices
 for (const sx of [-1, 1]) B(.22, 3.6, .22, '#5b3d26', -16 + sx * 3, 0, 19.6, true)
 B(6.4, 3, .25, '#7a4f2a', -16, .6, 19.6); B(7, .2, 1.4, '#9a3b2c', -16, 3.7, 19.4)
 const nbDraw = (g, w, h) => {
  const F = FONT
  g.fillStyle = '#c8a676'; g.fillRect(0, 0, w, h); for (let i = 0; i < 400; i++) { g.fillStyle = `rgba(90,60,30,${(i % 7) * .035})`; g.fillRect((i * 97) % w, (i * 53) % h, 2, 2) }
  g.fillStyle = '#1d5fa8'; g.fillRect(0, 0, w, 60); g.fillStyle = '#fff'; g.font = `700 38px ${F}`; g.textAlign = 'left'; g.fillText(TX.notice, 24, 44)
  const notes = TX.notes
  notes.forEach(([t, d], i) => { const x = 20 + i * 155; g.fillStyle = '#fbfaf6'; g.fillRect(x, 82, 136, 196); g.fillStyle = '#ffd23f'; g.fillRect(x, 82, 136, 8); g.fillStyle = '#16202c'; g.font = `700 22px ${F}`; g.fillText(t, x + 10, 124); g.fillStyle = '#3b4552'; g.font = `400 18px ${F}`; g.fillText(d, x + 10, 154); g.fillStyle = '#e8eef7'; for (let k = 0; k < 5; k++) g.fillRect(x + 10, 172 + k * 20, 116 - (k % 2) * 30, 8) })
 }
 const nbC = cvT(640, 300, nbDraw), nbT = texOf(nbC)
 const nbM = new T.Mesh(new T.PlaneGeometry(6, 2.8), new T.MeshBasicMaterial({map: nbT, color: '#c4c4c4'})); nbM.position.set(-16, 2.1, 19.46); nbM.rotation.y = Math.PI; scene.add(nbM)
 // big LED screen
 for (const sx of [-1, 1]) B(.4, 4, .4, '#3a3f46', 34 + sx * 4.6, 0, -25, true)
 B(10, 5.6, .5, '#1b1f25', 34, 4, -25.2)
 const scr = cv(512, 288, (g, w, h) => { const gr = g.createLinearGradient(0, 0, w, h); gr.addColorStop(0, '#1d5fa8'); gr.addColorStop(1, '#7a3fb0'); g.fillStyle = gr; g.fillRect(0, 0, w, h); g.fillStyle = 'rgba(255,255,255,.95)'; g.beginPath(); g.moveTo(w / 2 - 34, h / 2 - 44); g.lineTo(w / 2 - 34, h / 2 + 44); g.lineTo(w / 2 + 48, h / 2); g.fill() })
 const screen = new T.Mesh(new T.PlaneGeometry(9.4, 5.2), new T.MeshBasicMaterial({map: texOf(scr), toneMapped: false})); screen.position.set(34, 6.8, -24.9); scene.add(screen)
 // the promo video plays ON the screen (owner, 2026-12-09): a real YouTube iframe placed in 3D over the screen plane by CSS3DRenderer
 const css = CSS3DRenderer ? new CSS3DRenderer() : null, cssScene = new T.Scene()
 let tv = null
 // owner, 2026-12-09: the video stays INSIDE the screen - the layer sits BEHIND the 3D picture, which leaves a see-through hole only where the screen is visible
 if (css) { css.domElement.style.position = 'absolute'; css.domElement.style.inset = '0'; css.domElement.style.pointerEvents = 'none'; css.domElement.style.zIndex = '0'; host.style.isolation = 'isolate'; host.insertBefore(css.domElement, renderer.domElement); renderer.domElement.style.position = 'relative'; renderer.domElement.style.zIndex = '1' }
 const scrMat = screen.material, holeMat = new T.MeshBasicMaterial({color: '#000000', opacity: 0, transparent: true, blending: T.NoBlending, toneMapped: false})
 const showVideo = (url, title) => {
  if (tv) { cssScene.remove(tv); tv.element.remove(); tv = null; screen.material = scrMat }
  if (!url || !css) return
  screen.material = holeMat
  const f = document.createElement('iframe'); f.src = url; f.title = title || ''; f.allow = 'autoplay; accelerometer; encrypted-media; gyroscope; picture-in-picture'; f.allowFullscreen = true; f.referrerPolicy = 'strict-origin-when-cross-origin'
  Object.assign(f.style, {width: '940px', height: '520px', border: '0', pointerEvents: 'auto', background: '#000'})
  tv = new CSS3DObject(f); tv.position.copy(screen.position); tv.position.z += .02; tv.scale.setScalar(.01); cssScene.add(tv)
 }

 // feature billboards: each place's text printed on a roadside billboard on two posts, facing the visitor
 const BB = []
 const bbDraw = (g, w, h, r) => {
  const F = FONT
  g.fillStyle = '#fbfaf6'; g.fillRect(0, 0, w, h)
  g.fillStyle = r.acc; g.fillRect(0, 0, w, 22); g.fillStyle = '#1d5fa8'; g.fillRect(0, h - 56, w, 56)
  g.fillStyle = '#5b6470'; g.font = `600 30px ${F}`; g.fillText(TX.brand + ' · ' + r.name, 48, 78)
  g.fillStyle = '#16202c'; g.font = `700 64px ${F}`; g.fillText(r.title, 48, 150)
  let y = 212
  const wrap = (t, size, col, maxW) => { g.font = `400 ${size}px ${F}`; g.fillStyle = col; let line = ''; for (const wd of t.split(' ')) { const tt = line ? line + ' ' + wd : wd; if (g.measureText(tt).width > maxW && line) { g.fillText(line, 48, y); y += size * 1.35; line = wd } else line = tt } if (line) { g.fillText(line, 48, y); y += size * 1.35 } }
  const row = (t, tag, paid) => { g.fillStyle = '#e8eef7'; g.fillRect(48, y - 40, w - 96, 56); g.fillStyle = '#16202c'; g.font = `600 36px ${F}`; g.fillText(t, 70, y - 2); if (tag) { g.font = `700 28px ${F}`; g.fillStyle = paid ? '#5b6470' : '#1f7a3a'; g.textAlign = 'right'; g.fillText(tag, w - 70, y - 2); g.textAlign = 'left' } y += 68 }
  if (r.sub) { y += 4; wrap(r.sub, 38, '#3b4552', w - 96); y += 26 }
  if (r.items) r.items.forEach(([t, f]) => { g.fillStyle = r.acc; g.beginPath(); g.arc(70, y - 14, 18, 0, 7); g.fill(); g.strokeStyle = '#fff'; g.lineWidth = 5; g.beginPath(); g.moveTo(61, y - 14); g.lineTo(68, y - 6); g.lineTo(80, y - 22); g.stroke(); g.fillStyle = '#16202c'; g.font = `600 38px ${F}`; g.fillText(t, 104, y - 2); if (f) { g.font = `700 28px ${F}`; g.fillStyle = '#1f7a3a'; g.textAlign = 'right'; g.fillText(TX.free, w - 60, y - 2); g.textAlign = 'left' } y += 72 })
  if (r.cta) { g.fillStyle = '#1d5fa8'; g.font = `700 30px ${F}`; g.fillText(TX.ctaLine, 48, y + 6) }
  if (r.pkg) { y += 20; const y0 = y, cw = (w - 120) / 2
   const col = (list, x, tag, paid) => { y = y0; g.font = `700 34px ${F}`; g.fillStyle = paid ? '#5b6470' : '#1f7a3a'; g.fillText(tag, x, y - 10); y += 50; list.forEach(t => { g.fillStyle = '#e8eef7'; g.fillRect(x, y - 40, cw, 56); g.fillStyle = '#16202c'; g.font = `600 34px ${F}`; g.fillText(t, x + 20, y - 2); y += 68 }) }
   col(MODS.free, 48, TX.free, 0); col(MODS.paid, 72 + cw, TX.monthly, 1) }
  g.fillStyle = '#fff'; g.font = `700 30px ${F}`; g.fillText(TX.footer, 48, h - 18)
 }
 ROOMS.forEach(r => {
  const [bx, bz] = r.bbAt
  const tall = r.pkg ? 900 : 640, W = r.pkg ? 8.4 : 6.4, Hh = W * tall / (r.pkg ? 1440 : 1024)
  const c = cvT(r.pkg ? 1440 : 1024, tall, (g, w, h) => bbDraw(g, w, h, r)), tex = texOf(c)
  const grp = new T.Group(); grp.position.set(bx, 0, bz); grp.rotation.y = Math.atan2(0 - bx, 1 - bz); scene.add(grp)
  const post = M('#3a3f46')
  for (const sx of [-1, 1]) { const p = new T.Mesh(unit, post); p.scale.set(.28, 1.4 + Hh, .28); p.position.set(sx * W * .38, (1.4 + Hh) / 2, -.2); p.castShadow = true; grp.add(p) }
  const frame = new T.Mesh(unit, M('#2b3036')); frame.scale.set(W + .3, Hh + .3, .2); frame.position.set(0, 1.4 + Hh / 2, -.12); frame.castShadow = true; grp.add(frame)
  const face = new T.Mesh(new T.PlaneGeometry(W, Hh), new T.MeshBasicMaterial({map: tex, color: '#c4c4c4'})); face.position.set(0, 1.4 + Hh / 2, 0); grp.add(face)
  for (const sx of [-1, 1]) { const l = new T.Mesh(unit, post); l.scale.set(.12, .12, .8); l.position.set(sx * W * .3, 1.6 + Hh, .3); grp.add(l) }
  r.bb = [bx, bz]; const ry = grp.rotation.y; for (let t = -W / 2 - .2; t <= W / 2 + .2; t += .4) { const qx = bx + Math.cos(ry) * t, qz = bz - Math.sin(ry) * t; solids.push([qx - .35, qx + .35, qz - .35, qz + .35]) } BB.push([bx, bz, c, tex, r])
 })

 // trees, coconut palms, street lamps
 const trunkG = new T.CylinderGeometry(.18, .3, 1, 6), crownG = new T.IcosahedronGeometry(1, 1)
 const free = (x, z) => ROOMS.every(r => Math.hypot(r.at[0] - x, r.at[1] - z) > 5) && BB.every(b => Math.hypot(b[0] - x, b[1] - z) > 7) && !(x > -52 && x < -26 && z > -37 && z < -12) && !(x > 26 && x < 42 && z > -28 && z < -4)
 const tree = (x, z, s) => { const t = new T.Mesh(trunkG, M('#5b3d26')); t.scale.set(1, 2.6 * s, 1); t.position.set(x, 1.3 * s, z); t.castShadow = true; scene.add(t); for (let k = 0; k < 3; k++) { const c = new T.Mesh(crownG, M(['#3f6e2c', '#4d7f33', '#5a8c3a'][k])); c.scale.setScalar(s * (1.6 - k * .3)); c.position.set(x + (rnd() - .5) * s, 2.6 * s + 1 + k * .7 * s, z + (rnd() - .5) * s); c.castShadow = true; scene.add(c) } solids.push([x - .4, x + .4, z - .4, z + .4]) }
 const leafG = new T.PlaneGeometry(.8, 3.4); leafG.translate(0, 1.7, 0)
 const leafM = std({color: '#4c8a32', side: T.DoubleSide})
 const palm = (x, z) => { const h = 6 + rnd() * 2, g = new T.Group(); for (let i = 0; i < 6; i++) { const s = new T.Mesh(trunkG, M('#7a6146')); s.scale.set(.8 - i * .06, h / 6, .8 - i * .06); s.position.set(i * .12, h / 12 + i * h / 6, 0); s.castShadow = true; g.add(s) } for (let i = 0; i < 8; i++) { const l = new T.Mesh(leafG, leafM); l.position.set(.7, h, 0); l.rotation.set(0, i * Math.PI / 4, 1.1 + rnd() * .3, 'YXZ'); l.castShadow = true; g.add(l) } g.position.set(x, 0, z); scene.add(g); solids.push([x - .4, x + .4, z - .4, z + .4]) }
 for (let i = 0; i < 40; i++) { const side = i % 2 ? 1 : -1, x = side * (28 + rnd() * 38), z = -48 + rnd() * 70; if ((Math.abs(x) > 48 && z > -34 && z < 14) || !free(x, z)) continue; tree(x, z, .9 + rnd() * .5) }
 for (const x of [-12, -8, 8, 12]) palm(x, 21.5)
 for (let x = -60; x <= 60; x += 15) if (Math.abs(x) > 8) tree(x, 41 + rnd() * 3, 1 + rnd() * .4)
 const bulbM = new T.MeshBasicMaterial({color: '#ffd08a', toneMapped: false}), bulbG = new T.SphereGeometry(.22, 10, 8)
 for (let x = -63; x <= 63; x += 14) { B(.15, 6, .15, '#2b2f36', x, 0, 28.4, true); B(1.4, .12, .2, '#2b2f36', x - .6, 6, 28.4); const b = new T.Mesh(bulbG, bulbM); b.position.set(x - 1.2, 5.9, 28.4); scene.add(b) }

 // zebra crossing in front of the gate, stop lines and traffic signals
 for (let z = 28.6; z < 35.8; z += 1) B(4.4, .025, .55, '#f4f2ea', 0, .012, z)
 B(.3, .025, 4, '#f4f2ea', -3.4, .012, 30.1); B(.3, .025, 4, '#f4f2ea', 3.4, .012, 33.9)
 const lampOn = c => std({color: c, emissive: c, emissiveIntensity: 2.2, roughness: .4}), lampOff = c => std({color: '#2a2a2a', emissive: c, emissiveIntensity: .05})
 const SIG = {red: [], yel: [], grn: [], pr: [], pg: []}
 const ballG = new T.SphereGeometry(.17, 12, 10)
 const sigHead = (x, z, ry, kinds) => { const g = new T.Group(); g.position.set(x, 0, z); g.rotation.y = ry; scene.add(g); B(.4, 1.3, .3, '#1c1f24', 0, 3.2, 0, false, g); kinds.forEach(([k, c], i) => { const b = new T.Mesh(ballG, lampOff(c)); b.position.set(0, 4.25 - i * .42, .17); b.userData = {c}; g.add(b); SIG[k].push(b) }); return g }
 for (const [x, z, ry] of [[-3.2, 27.7, -Math.PI / 2], [3.2, 36.5, Math.PI / 2]]) {
  B(.16, 4.6, .16, '#2b2f36', x, 0, z, true)
  sigHead(x, z, ry, [['red', '#ff3b30'], ['yel', '#ffb020'], ['grn', '#2fd36b']])
  // pedestrian signal facing the crossing
  const pg = new T.Group(); pg.position.set(x + (x < 0 ? .35 : -.35), 0, z); pg.rotation.y = z > 32 ? Math.PI : 0; scene.add(pg)
  B(.36, .8, .25, '#1c1f24', 0, 2.2, 0, false, pg)
  for (const [k, c, y] of [['pr', '#ff3b30', 2.8], ['pg', '#2fd36b', 2.4]]) { const b = new T.Mesh(new T.BoxGeometry(.26, .3, .05), lampOff(c)); b.position.set(0, y, z > 32 ? -.14 : .14); b.userData = {c}; pg.add(b); SIG[k].push(b) }
 }
 let light = ''
 const setLight = st => { if (st === light) return; light = st; const on = {red: st === 'red', yel: st === 'yel', grn: st === 'grn', pr: st !== 'red', pg: st === 'red'}; for (const k in SIG) SIG[k].forEach(b => { b.material = on[k] ? lampOn(b.userData.c) : lampOff(b.userData.c) }) }
 setLight('grn')

 // traffic: rickshaws and a bus
 const wheelG = new T.TorusGeometry(.35, .07, 6, 14)
 const rickshaw = c => { const g = new T.Group(); B(1.8, .5, .9, c, 0, .45, 0, false, g); B(.9, .8, .9, '#2b2f36', -.4, .95, 0, false, g); const hood = new T.Mesh(new T.CylinderGeometry(.6, .6, 1, 10, 1, true, 0, Math.PI), std({color: c, side: T.DoubleSide})); hood.rotation.set(Math.PI / 2, 0, Math.PI / 2); hood.position.set(-.4, 1.75, 0); hood.castShadow = true; g.add(hood); for (const [x, z] of [[-.6, .5], [-.6, -.5], [.9, 0]]) { const w = new T.Mesh(wheelG, M('#151515')); w.position.set(x, .35, z); g.add(w) } B(.35, .7, .35, '#e9e2d2', .8, .8, 0, false, g); return g }
 const cars = []
 for (let i = 0; i < 5; i++) { const r = rickshaw(['#d6336c', '#1d5fa8', '#2f9e44', '#f08c00', '#7048e8'][i]); r.position.set(-60 + i * 30, 0, 30.2); scene.add(r); cars.push({o: r, v: 3 + rnd() * 1.5, half: 1, w: .55, cur: 0}) }
 const bus = new T.Group(); B(10, 2.6, 2.4, '#c92a2a', 0, .5, 0, false, bus); B(9.6, .8, 2.45, '#f1e6c9', 0, 1.9, 0, false, bus); B(.1, .8, 2.2, std({color: '#ffe6a8', emissive: '#ffcf70', emissiveIntensity: 1.5 * glow}), -5.05, 1.9, 0, false, bus)
 for (const x of [-3.4, 3.4]) for (const z of [-1.2, 1.2]) { const w = new T.Mesh(new T.CylinderGeometry(.5, .5, .3, 14), M('#151515')); w.rotation.x = Math.PI / 2; w.position.set(x, .5, z); bus.add(w) }
 bus.position.set(40, 0, 34); scene.add(bus); cars.push({o: bus, v: -6, half: 5.1, w: 1.25, cur: 0})


 // the player: a student in uniform with a school bag
 const hero = new T.Group()
 const SKIN = std({color: '#a8704a', roughness: .6}), SHIRT = std({color: '#f5f5f2', roughness: .8}), PANT = std({color: '#1f2a44', roughness: .75}), SHOE = std({color: '#141414', roughness: .4}), HAIR = std({color: '#17120e', roughness: .9}), BAG = std({color: '#1d5fa8', roughness: .7})
 const cyl = (rt, rb, h, m, seg = 14) => { const o = new T.Mesh(new T.CylinderGeometry(rt, rb, h, seg), m); o.position.y = -h / 2; return o }
 const ball = (r, m, sx = 1, sy = 1, sz = 1) => { const o = new T.Mesh(new T.SphereGeometry(r, 18, 14), m); o.scale.set(sx, sy, sz); return o }
 const joint = (parent, x, y, z) => { const g = new T.Group(); g.position.set(x, y, z); parent.add(g); return g }
 // legs: thigh -> knee -> shin -> shoe
 const mkLeg = sx => { const hip = joint(hero, sx * .1, .92, 0); hip.add(cyl(.085, .07, .46, PANT)); const knee = joint(hip, 0, -.46, 0); knee.add(cyl(.068, .055, .42, PANT)); const sh = ball(.075, SHOE, 1, .6, 1.9); sh.position.set(0, -.44, .06); knee.add(sh); const sole = new T.Mesh(new T.BoxGeometry(.13, .03, .27), std({color: '#e8e4dc'})); sole.position.set(0, -.48, .06); knee.add(sole); return [hip, knee] }
 const [legL, kneeL] = mkLeg(-1), [legR, kneeR] = mkLeg(1)
 // hips, belt, torso, collar
 const pelvis = ball(.17, PANT, 1.05, .55, .7); pelvis.position.y = .95; hero.add(pelvis)
 const belt = cyl(.165, .165, .06, std({color: '#2a1d14', roughness: .5}), 20); belt.position.y = 1.04; hero.add(belt)
 const torso = new T.Mesh(new T.CylinderGeometry(.2, .16, .5, 20), SHIRT); torso.scale.z = .68; torso.position.y = 1.27; hero.add(torso)
 const chest = ball(.2, SHIRT, 1, .45, .7); chest.position.y = 1.5; hero.add(chest)
 for (const sx of [-1, 1]) { const c = new T.Mesh(new T.BoxGeometry(.09, .05, .02), SHIRT); c.position.set(sx * .045, 1.58, .1); c.rotation.z = sx * .5; hero.add(c) }
 const badge = new T.Mesh(new T.BoxGeometry(.06, .07, .01), std({color: '#1d5fa8'})); badge.position.set(-.09, 1.42, .135); hero.add(badge)
 for (let i = 0; i < 4; i++) { const bt = ball(.008, std({color: '#cfcfcf'})); bt.position.set(0, 1.5 - i * .1, .137); hero.add(bt) }
 // arms: short white sleeve, forearm, hand
 const mkArm = sx => { const sh = joint(hero, sx * .23, 1.5, 0); const sl = cyl(.065, .06, .2, SHIRT); sh.add(sl); const up = cyl(.045, .042, .3, SKIN); sh.add(up); const el = joint(sh, 0, -.3, 0); el.add(cyl(.042, .036, .26, SKIN)); const hd = ball(.045, SKIN, .8, 1.15, .65); hd.position.y = -.3; el.add(hd); sh.rotation.z = sx * .08; return [sh, el] }
 const [armL, elL] = mkArm(-1), [armR, elR] = mkArm(1)
 // neck, head, face, hair
 const neck = cyl(.05, .055, .12, SKIN); neck.position.y = 1.66; hero.add(neck)
 const headG = joint(hero, 0, 1.74, 0)
 headG.add(ball(.115, SKIN, .92, 1.08, 1)); const jaw = ball(.09, SKIN, 1, .8, 1); jaw.position.set(0, -.06, .02); headG.add(jaw)
 for (const sx of [-1, 1]) { const ear = ball(.025, SKIN, .5, 1, .8); ear.position.set(sx * .105, 0, 0); headG.add(ear); const eye = ball(.016, std({color: '#ffffff', roughness: .3})); eye.position.set(sx * .04, .015, .1); headG.add(eye); const pu = ball(.009, std({color: '#1b120c'})); pu.position.set(sx * .04, .015, .113); headG.add(pu); const br = new T.Mesh(new T.BoxGeometry(.045, .01, .01), HAIR); br.position.set(sx * .042, .045, .105); headG.add(br) }
 const nose = ball(.018, SKIN, .8, 1, 1.2); nose.position.set(0, -.02, .115); headG.add(nose)
 const mouth = new T.Mesh(new T.BoxGeometry(.04, .008, .01), std({color: '#6e3b2a'})); mouth.position.set(0, -.065, .1); headG.add(mouth)
 const hair = new T.Mesh(new T.SphereGeometry(.122, 20, 14, 0, Math.PI * 2, 0, Math.PI * .55), HAIR); hair.scale.set(.95, 1.05, 1.05); hair.position.set(0, .015, -.008); hair.rotation.x = -.25; headG.add(hair)
 const fringe = ball(.06, HAIR, 1.6, .5, .8); fringe.position.set(0, .08, .07); headG.add(fringe)
 // school bag with straps
 const bag = new T.Mesh(new T.BoxGeometry(.32, .38, .14), BAG); bag.position.set(0, 1.3, -.2); hero.add(bag)
 const flap = ball(.16, BAG, 1, .35, .5); flap.position.set(0, 1.47, -.2); hero.add(flap)
 const pocket = new T.Mesh(new T.BoxGeometry(.22, .14, .04), std({color: '#174c87'})); pocket.position.set(0, 1.2, -.29); hero.add(pocket)
 for (const sx of [-1, 1]) { const st = new T.Mesh(new T.BoxGeometry(.04, .42, .015), std({color: '#123a66'})); st.position.set(sx * .1, 1.36, .14); st.rotation.z = sx * -.06; hero.add(st) }
 hero.traverse(o => { if (o.isMesh) o.castShadow = true })
 scene.add(hero)
 const P = {x: 0, z: 38.6, yaw: Math.PI, camYaw: 0, pitch: .32, phase: 0, speed: 0}

 // bloom
 const composer = new EffectComposer(renderer)
 composer.addPass(new RenderPass(scene, cam))
 composer.addPass(new UnrealBloomPass(new T.Vector2(256, 256), night ? .35 : .12, .4, .9)); composer.addPass(new OutputPass())
 let useBloom = true

 // input
 const keys = {}
 let auto = null
 on(window, 'keydown', e => { if (paused || e.target?.closest?.('input,select,textarea')) return; const k = e.key.toLowerCase(); keys[k] = 1; if (['arrowup', 'arrowdown', 'arrowleft', 'arrowright', 'w', 'a', 's', 'd'].includes(k)) { auto = null; hideHint(); if (k.startsWith('arrow')) e.preventDefault() } })
 on(window, 'keyup', e => { keys[e.key.toLowerCase()] = 0 })
 let drag = null
 const cvs = renderer.domElement
 on(cvs, 'pointerdown', e => { drag = {x: e.clientX, y: e.clientY, id: e.pointerId}; cvs.setPointerCapture(e.pointerId); hideHint() })
 on(cvs, 'pointermove', e => { if (!drag || e.pointerId !== drag.id) return; P.camYaw -= (e.clientX - drag.x) * .006; P.pitch = Math.max(.05, Math.min(1.1, P.pitch + (e.clientY - drag.y) * .004)); drag.x = e.clientX; drag.y = e.clientY })
 on(window, 'pointerup', () => { drag = null })
 const joy = {x: 0, y: 0, id: null}, J = joyEl, K = knobEl
 const joyMove = e => { const r = J.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height / 2, Rr = r.width / 2 - 10; let dx = e.clientX - cx, dy = e.clientY - cy; const l = Math.hypot(dx, dy); if (l > Rr) { dx *= Rr / l; dy *= Rr / l } joy.x = dx / Rr; joy.y = dy / Rr; K.style.transform = `translate(${dx}px,${dy}px)` }
 if (J) on(J, 'pointerdown', e => { joy.id = e.pointerId; J.setPointerCapture(e.pointerId); auto = null; hideHint(); joyMove(e) })
 if (J) on(J, 'pointermove', e => { if (e.pointerId === joy.id) joyMove(e) })
 const joyEnd = () => { joy.id = null; joy.x = joy.y = 0; if (K) K.style.transform = '' }
 if (J) { on(J, 'pointerup', joyEnd); on(J, 'pointercancel', joyEnd) }
 const hideHint = () => {}

 // guided tour: the student runs to the chosen place
 let cur = -1, target = 0
 const setObjective = i => { target = i; onObjective?.(i) }
 const goTo = i => { setObjective(i); auto = {i, stuck: 0} }
 const next = () => goTo(cur < 0 ? target : (cur + 1) % ROOMS.length)
 const prev = () => goTo((Math.max(cur, 0) + ROOMS.length - 1) % ROOMS.length)

 const R = .4
 const carHit = (x, z) => cars.some(c => Math.abs(x - c.o.position.x) < c.half + R && Math.abs(z - c.o.position.z) < c.w + R)
 const hit = (x, z) => x < -72 || x > 72 || z < -49 || z > 39 || carHit(x, z) || solids.some(s => x > s[0] - R && x < s[1] + R && z > s[2] - R && z < s[3] + R)
 const resize = () => { const w = host.clientWidth || innerWidth, h = host.clientHeight || innerHeight; renderer.setSize(w, h, false); composer.setSize(w, h); css?.setSize(w, h); cam.aspect = w / h; cam.fov = w < 700 ? 70 : 58; cam.updateProjectionMatrix() }
 on(window, 'resize', resize); resize()
 // the video layer must match the 3D area's real size; the area can change size after start (loading screen, phone bars)
 if (typeof ResizeObserver !== 'undefined') { const ro = new ResizeObserver(resize); ro.observe(host); offs.push(() => ro.disconnect()) }

 const camPos = new T.Vector3(0, 6, 40), look = new T.Vector3(), want3 = new T.Vector3()
 let last = performance.now(), frames = 0, t0 = last, stage = 0, tStart = last, intro = {z: 37.2, go: 0}
 const loop = now => {
  if (disposed) return
  raf = requestAnimationFrame(loop)
  const dt = Math.min(.05, (now - last) / 1000); last = now
  if (document.hidden || paused) return
  let mx = 0, mz = 0, run = keys.shift
  if (intro && (auto || keys.w || keys.a || keys.s || keys.d || keys.arrowup || keys.arrowdown || keys.arrowleft || keys.arrowright || joy.x || joy.y)) intro = null
  if (intro && !auto) {
   const tt = (now - tStart) / 1000
   if (intro.go || (light === 'red' && tt > 5.2)) {
    intro.go = 1
    const tx = 0, tz = intro.z, dx = tx - P.x, dz = tz - P.z, d = Math.hypot(dx, dz)
    if (d < .6) { if (intro.z === 37.2) intro.z = 20.5; else intro = null }
    else { mx = dx / d; mz = dz / d }
   }
  }
  if (auto) {
   const goal = ROOMS[auto.i].at, outside = P.z > 23 && goal[1] < 23, t = outside ? (Math.abs(P.x) > 1.5 ? [0, 26.5] : [0, 21]) : goal, dx = t[0] - P.x, dz = t[1] - P.z, d = Math.hypot(dx, dz)
   const arrive = () => { const r = ROOMS[auto.i], lk = (!r.faceLook && r.bb) || r.look; if (lk) { P.yaw = Math.atan2(lk[0] - P.x, lk[1] - P.z); P.camYaw = P.yaw + Math.PI } auto = null }
   if (outside) { if (d < .8) { /* next waypoint */ } else { mx = dx / d; mz = dz / d; run = true } }
   else if (d < .8) arrive()
   else if (auto.stuck > 1.2) { P.x = t[0]; P.z = t[1] + 1.5; arrive() }
   else { mx = dx / d; mz = dz / d; run = d > 6 }
  } else if (!(intro && intro.go)) {
   const f = (keys.arrowup || keys.w ? 1 : 0) - (keys.arrowdown || keys.s ? 1 : 0) - joy.y
   const s = (keys.arrowright || keys.d ? 1 : 0) - (keys.arrowleft || keys.a ? 1 : 0) + joy.x
   mx = -Math.sin(P.camYaw) * f + Math.cos(P.camYaw) * s; mz = -Math.cos(P.camYaw) * f - Math.sin(P.camYaw) * s
   const l = Math.hypot(mx, mz); if (l > 1) { mx /= l; mz /= l }
   if (Math.hypot(joy.x, joy.y) > .85) run = true
  }
  const want = Math.hypot(mx, mz) * (run ? 7.5 : 3.6)
  P.speed += (want - P.speed) * Math.min(1, dt * 8)
  if (want > .01) {
   const yaw = Math.atan2(mx, mz); let dy = yaw - P.yaw; dy = Math.atan2(Math.sin(dy), Math.cos(dy)); P.yaw += dy * Math.min(1, dt * 10)
   const l = Math.hypot(mx, mz), nx = P.x + mx / l * P.speed * dt, nz = P.z + mz / l * P.speed * dt
   const bx = hit(nx, P.z), bz = hit(P.x, nz)
   if (!bx) P.x = nx
   if (!bz) P.z = nz
   if (auto) { auto.stuck = bx && bz ? auto.stuck + dt : 0; const dyc = P.yaw + Math.PI - P.camYaw; P.camYaw += Math.atan2(Math.sin(dyc), Math.cos(dyc)) * Math.min(1, dt * 1.5) }
  }
  // walk cycle
  P.phase += P.speed * dt * 2.4
  const sw = Math.sin(P.phase) * Math.min(1, P.speed / 3.6) * .7
  const amp = Math.min(1, P.speed / 3.6), kn = p => Math.max(0, Math.sin(P.phase + p)) * 1.1 * amp + .05
  legL.rotation.x = -sw; legR.rotation.x = sw; kneeL.rotation.x = kn(0); kneeR.rotation.x = kn(Math.PI); armL.rotation.x = sw * .8; armR.rotation.x = -sw * .8; elL.rotation.x = elR.rotation.x = -.25 - .35 * amp; headG.rotation.x = .04 * Math.sin(P.phase * 2) * amp
  hero.position.set(P.x, Math.abs(Math.cos(P.phase)) * Math.min(.08, P.speed * .012), P.z); hero.rotation.y = P.yaw
  // follow camera
  const dist = phone ? 7.5 : 8.5
  want3.set(P.x + Math.sin(P.camYaw) * dist * Math.cos(P.pitch), 1.6 + Math.sin(P.pitch) * dist, P.z + Math.cos(P.camYaw) * dist * Math.cos(P.pitch))
  camPos.lerp(want3, Math.min(1, dt * 5)); cam.position.copy(camPos)
  look.set(P.x, 1.5, P.z); cam.lookAt(look)
  sun.position.set(P.x + sunDir.x * 150, sunDir.y * 150 + 30, P.z + sunDir.z * 150); sun.target.position.set(P.x, 0, P.z)
  // the world moves
  // signal cycle: 16 s; red for walkers from 4 s to 11 s of each cycle
  const ct = ((now - tStart) / 1000) % 16
  setLight(ct < 3 ? 'grn' : ct < 4.2 ? 'yel' : ct < 11 ? 'red' : 'grn')
  for (const c of cars) {
   const dir = Math.sign(c.v), front = c.o.position.x + dir * c.half, stopX = -3.6 * dir
   let go = 1
   if (light !== 'grn') { const gap = (stopX - front) * dir; if (gap > -.2 && gap < 9) go = Math.max(0, Math.min(1, gap / 3)) }
   { const gap = (P.x - front) * dir; if (Math.abs(P.z - c.o.position.z) < c.w + 1 && gap > -.5 && gap < 6) go = Math.min(go, Math.max(0, (gap - 1.2) / 3)) }
   for (const o of cars) if (o !== c && Math.sign(o.v) === dir) { const back = o.o.position.x - dir * o.half, gap = (back - front) * dir; if (gap > 0 && gap < 6) go = Math.min(go, Math.max(0, (gap - 1.2) / 3)) }
   c.cur += (Math.abs(c.v) * go - c.cur) * Math.min(1, dt * 3)
   c.o.position.x += dir * c.cur * dt; if (c.o.position.x > 95) c.o.position.x = -95; if (c.o.position.x < -95) c.o.position.x = 95
  }
  // the place the student stands in
  let near = -1
  ROOMS.forEach((r, i) => { if (Math.hypot(r.at[0] - P.x, r.at[1] - P.z) < 3.2) near = i })
  if (near !== cur) { cur = near; onNear?.(near); if (near >= 0 && target === near) setObjective((near + 1) % ROOMS.length) }
  // with the video on, draw without bloom so the screen's see-through hole is kept
  if (useBloom && !tv) composer.render(); else renderer.render(scene, cam)
  if (tv) css.render(cssScene, cam)
  frames++
  if (now - t0 > 3000 && stage < 2) {
   const fps = frames / ((now - t0) / 1000); frames = 0; t0 = now
   if (fps < 28 && stage === 0) { useBloom = false; renderer.shadowMap.enabled = false; scene.traverse(o => { if (o.material) [].concat(o.material).forEach(m => m.needsUpdate = true) }); stage = 1 }
   else if (fps < 20 && stage === 1) { onSlow?.(); stage = 2 }
   else stage = 2
  }
 }

 setObjective(0)
 raf = requestAnimationFrame(loop)
 // a canvas never asks for a web font by itself: load both families, then redraw the words
 if (document.fonts) Promise.all(['400 20px Tinos', '700 20px Tinos', '400 20px SolaimanLipi', '700 20px SolaimanLipi'].map(f => document.fonts.load(f, 'অa').catch(() => null))).then(() => document.fonts.ready).then(() => { if (!disposed) redrawWords() })
 return {
  goTo, next, prev,
  setPaused: v => { paused = !!v },
  showVideo,
  setText: (rooms, text, modules) => { rooms.forEach((r, i) => Object.assign(ROOMS[i], r)); TX = text; MODS = modules; redrawWords() },
  dispose: () => {
   disposed = true; cancelAnimationFrame(raf); offs.forEach(f => f())
   scene.traverse(o => { if (o.geometry) o.geometry.dispose(); [].concat(o.material || []).forEach(m => { for (const k in m) if (m[k] && m[k].isTexture) m[k].dispose(); m.dispose() }) })
   composer.dispose?.(); renderer.dispose(); renderer.domElement.remove(); showVideo(null); css?.domElement.remove()
  },
 }
}
