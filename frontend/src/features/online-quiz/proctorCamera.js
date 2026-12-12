import api from '../../api/axios'

const PHOTO_EVERY_MS = 20000   // D247 (16): one picture every 15-30 seconds
const VIDEO_PART_MS = 30000
const RETRIES = 3

/** ask for the camera (no sound, low quality); null when it is refused or not available */
export async function openCamera() {
  try { return await navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 320 }, height: { ideal: 240 }, frameRate: { ideal: 10 } }, audio: false }) } catch { return null }
}

/** D247 OQZ.4: photos or short low-quality video parts uploaded during the exam; returns stop() */
export function startRecording(stream, examId, mode, startSequence = 1) {
  let seq = startSequence
  let stopped = false
  const send = (blob, name, attempt = 0) => {
    if (!blob || !blob.size) return
    const n = seq++
    const go = (tries) => {
      const fd = new FormData()
      fd.append('file', blob, name); fd.append('sequence', String(n))
      api.post(`/online-exams/${examId}/recordings`, fd).catch((e) => { if (e.response?.status !== 422 && tries < RETRIES) setTimeout(() => go(tries + 1), 5000) })
    }
    go(attempt)
  }
  if (mode === 'video' && typeof window.MediaRecorder === 'function') {
    const rec = new window.MediaRecorder(stream, { mimeType: window.MediaRecorder.isTypeSupported?.('video/webm') ? 'video/webm' : undefined, videoBitsPerSecond: 150000 })
    rec.ondataavailable = (ev) => send(ev.data, `part-${seq}.webm`)
    rec.start(VIDEO_PART_MS)
    return () => { if (stopped) return; stopped = true; try { rec.stop() } catch { /* already stopped */ } stream.getTracks().forEach(t => t.stop()) }
  }
  const video = document.createElement('video')
  video.muted = true; video.playsInline = true; video.srcObject = stream
  video.play?.()?.catch?.(() => {})
  const snap = () => {
    const canvas = document.createElement('canvas')
    canvas.width = video.videoWidth || 320; canvas.height = video.videoHeight || 240
    try { canvas.getContext('2d')?.drawImage(video, 0, 0, canvas.width, canvas.height) } catch { return }
    canvas.toBlob?.((b) => send(b, `photo-${seq}.jpg`), 'image/jpeg', 0.6)
  }
  const first = setTimeout(snap, 2000)
  const h = setInterval(snap, PHOTO_EVERY_MS)
  return () => { if (stopped) return; stopped = true; clearTimeout(first); clearInterval(h); stream.getTracks().forEach(t => t.stop()) }
}
