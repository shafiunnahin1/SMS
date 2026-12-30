import { useState } from 'react'

/** D394 (1) UPL.1: how much of a file was really sent. `track(file, send)` calls send(config) with axios' progress callback; without a file
 *  send() gets nothing. `sent` = percent or null; `done` = the name of the file the server took. */
export function useUploadProgress() {
  const [state, setState] = useState({ sent: null, done: null })
  const track = async (file, send) => {
    if (!file) return send()
    setState({ sent: 0, done: null })
    try {
      const out = await send({ onUploadProgress: e => e.total && setState({ sent: Math.min(100, Math.round((e.loaded / e.total) * 100)), done: null }) })
      setState({ sent: null, done: out === false ? null : file.name })
      return out
    } catch (e) { setState({ sent: null, done: null }); throw e }
  }
  return { ...state, track }
}
