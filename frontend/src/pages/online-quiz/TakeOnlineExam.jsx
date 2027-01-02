import { useCallback, useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useBlocker, useParams } from 'react-router-dom'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { ErrorState } from '../../components/StateViews'
import { Input } from '../../components/FormField'
import DirIcon from '../../components/DirIcon'
import { openCamera, startRecording } from '../../features/online-quiz/proctorCamera'

const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H']
const RETRY_MS = 5000
const clock = (ms) => { const s = Math.max(0, Math.floor(ms / 1000)); const h = Math.floor(s / 3600); const m = Math.floor((s % 3600) / 60); return `${h ? `${h}:` : ''}${String(m).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}` }
const fsElement = () => document.fullscreenElement ?? document.webkitFullscreenElement ?? null
const canFullscreen = () => Boolean(document.documentElement.requestFullscreen || document.documentElement.webkitRequestFullscreen)
const enterFullscreen = () => { const el = document.documentElement; const go = el.requestFullscreen ?? el.webkitRequestFullscreen; try { return Promise.resolve(go?.call(el)).catch(() => {}) } catch { return Promise.resolve() } }
const exitFullscreen = () => { try { if (fsElement()) (document.exitFullscreen ?? document.webkitExitFullscreen)?.call(document) } catch { /* not available */ } }

// D247 OQZ.3 /student/quiz/:id: the start screen (rules; full screen asked on Start), the running exam page by page as the server sends it
// (time from the server: the exam's countdown and, with automatic page change, the page's own), answers saved as they change (D237: save
// status, retry, warning before leaving; a locked page's answers are refused by the server), full-screen and tab exits noted and the page
// blurred until the student returns, the confirm step with unanswered numbers, and the result (score, own rank, answers) once it may be shown.
export default function TakeOnlineExam() {
  const { t } = useTranslation()
  const { id } = useParams()
  const qc = useQueryClient()
  const exam = useQuery({ queryKey: ['oqz', 'mine'], queryFn: () => api.get('/student/online-exams').then(r => r.data.data) })
  const result = useQuery({ queryKey: ['oqz', 'my-result', id], retry: false,
    queryFn: () => api.get(`/online-exams/${id}/my-result`).then(r => r.data.data).catch(e => { if (e.response?.status === 404) return null; throw e }) })
  const [run, setRun] = useState(null)   // {deadline, offset, pages, settings, page}
  const [given, setGiven] = useState({})
  const [locked, setLocked] = useState([])
  const [now, setNow] = useState(() => Date.now())
  const [busy, setBusy] = useState(false)
  const [saveState, setSaveState] = useState('saved')
  const [away, setAway] = useState(false)
  const pending = useRef({})
  const timer = useRef(null)
  const stopCamera = useRef(null)   // D247 OQZ.4
  const info = (exam.data ?? []).find(x => String(x.id) === String(id))
  const running = Boolean(run)

  const event = useCallback((type) => { api.post(`/online-exams/${id}/events`, { type }).catch(() => {}) }, [id])
  const finish = useCallback((data) => {
    setRun(null); exitFullscreen(); stopCamera.current?.()
    qc.setQueryData(['oqz', 'my-result', id], data); qc.invalidateQueries({ queryKey: ['oqz', 'mine'] })
  }, [id])
  const timeOver = useCallback(() => { setRun(null); exitFullscreen(); stopCamera.current?.(); result.refetch(); qc.invalidateQueries({ queryKey: ['oqz', 'mine'] }) }, [id])

  const start = async () => {
    setBusy(true)
    if (info?.require_fullscreen && canFullscreen()) await enterFullscreen()
    // D247 (16): a camera exam does not start without the camera
    const stream = info?.camera ? await openCamera() : null
    if (info?.camera && !stream) { exitFullscreen(); setBusy(false); useUiStore.getState().addToast(t('oqz.take.camera_needed'), 'error'); return }
    try {
      const d = (await api.post(`/online-exams/${id}/start`)).data.data
      if (stream) stopCamera.current = startRecording(stream, id, d.settings.proctor_mode, d.recordings_next ?? 1)
      const offset = new Date(d.server_time).getTime() - Date.now()
      setGiven(Object.fromEntries(d.page.questions.filter(q => q.answer != null).map(q => [q.id, q.answer])))
      setRun({ ...d, offset }); setLocked(d.page.locked ? d.page.questions.map(q => q.id) : [])
    } catch (e) { exitFullscreen(); stream?.getTracks().forEach(x => x.stop()); useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error'); result.refetch() } finally { setBusy(false) }
  }

  useEffect(() => { if (!running) return undefined; const h = setInterval(() => setNow(Date.now()), 1000); return () => clearInterval(h) }, [running])
  useEffect(() => () => { clearTimeout(timer.current); stopCamera.current?.() }, [])

  // D237 (3): a failed save keeps the answers and retries; a 422 means the time is over
  const save = useCallback(function retry() {
    const sent = { ...pending.current }
    if (!Object.keys(sent).length) return Promise.resolve()
    return api.post(`/online-exams/${id}/answers`, { answers: sent })
      .then((r) => {
        for (const k of Object.keys(sent)) if (pending.current[k] === sent[k]) delete pending.current[k]
        const refused = r.data.data.refused ?? []
        if (refused.length) { setLocked(l => [...new Set([...l, ...refused])]); useUiStore.getState().addToast(t('oqz.take.refused'), 'error') }
        if (!Object.keys(pending.current).length) setSaveState('saved')
      })
      .catch((e) => {
        if (e.response?.status === 422) { pending.current = {}; setSaveState('saved'); timeOver(); return }
        setSaveState('failed'); clearTimeout(timer.current); timer.current = setTimeout(retry, RETRY_MS)
      })
  }, [id])
  const answer = (qid, v) => {
    setGiven(g => ({ ...g, [qid]: v }))
    pending.current = { ...pending.current, [qid]: v }
    setSaveState('saving'); clearTimeout(timer.current); timer.current = setTimeout(save, 600)
  }

  const goTo = useCallback(async (n) => {
    clearTimeout(timer.current); await save()
    try {
      const p = (await api.post(`/online-exams/${id}/page`, { page: n })).data.data
      setGiven(g => ({ ...g, ...Object.fromEntries(p.questions.filter(q => q.answer != null).map(q => [q.id, q.answer])) }))
      setLocked(l => p.locked ? [...new Set([...l, ...p.questions.map(q => q.id)])] : l)
      setRun(r => r && { ...r, page: p })
    } catch (e) { if (e.response?.status === 422 && e.response?.data?.error !== 'oe_no_back') timeOver(); else useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error') }
  }, [id, save])

  const submit = useCallback(async () => {
    setBusy(true); clearTimeout(timer.current)
    try { await save(); finish((await api.post(`/online-exams/${id}/submit`)).data.data) }
    catch (e) { if (e.response?.status === 422) timeOver(); else useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error') }
    finally { setBusy(false) }
  }, [id, save])

  const serverNow = now + (run?.offset ?? 0)
  const left = run ? new Date(run.deadline).getTime() - serverNow : 0
  const pageLeft = run?.page?.ends_at ? new Date(run.page.ends_at).getTime() - serverNow : null
  const over = running && left <= 0
  const pageOver = running && pageLeft !== null && pageLeft <= 0
  useEffect(() => { if (over) submit() }, [over])   // time-up: what is saved counts, no dialog
  useEffect(() => { if (pageOver && !over) { if (run.page.number < run.page.of) goTo(run.page.number + 1); else submit() } }, [pageOver, run?.page?.number])

  // D247 (15): leaving full screen or the tab blurs the page and is noted for the examiner
  useEffect(() => {
    if (!running) return undefined
    const onFs = () => { if (!run.settings.require_fullscreen) return; if (fsElement()) { setAway(false); event('fullscreen_return') } else { setAway(true); event('fullscreen_exit') } }
    const onVis = () => { if (document.hidden) { setAway(true); event('page_hidden') } else { event('page_visible'); if (!run.settings.require_fullscreen || fsElement() || !canFullscreen()) setAway(false) } }
    document.addEventListener('fullscreenchange', onFs); document.addEventListener('webkitfullscreenchange', onFs); document.addEventListener('visibilitychange', onVis)
    return () => { document.removeEventListener('fullscreenchange', onFs); document.removeEventListener('webkitfullscreenchange', onFs); document.removeEventListener('visibilitychange', onVis) }
  }, [running])

  // D237 (4): warn before leaving while the exam runs
  useEffect(() => {
    if (!running) return undefined
    const warn = (e) => { e.preventDefault(); e.returnValue = '' }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [running])
  const blocker = useBlocker(running)
  useEffect(() => { if (blocker.state === 'blocked') { if (window.confirm(t('oqz.take.leave'))) blocker.proceed(); else blocker.reset() } }, [blocker.state])

  // D237 (1): the confirm step with the unanswered numbers on this page and the pages not yet opened
  const askSubmit = () => {
    const qs = run.page.questions
    const open = qs.map((q, i) => ((given[q.id] ?? '') === '' ? i + 1 : null)).filter(Boolean)
    const unseen = run.page.of - run.page.number
    useUiStore.getState().openConfirm({ title: t('oqz.take.confirm_title'), confirmLabel: t('oqz.take.submit'), onConfirm: submit,
      description: [open.length ? t('oqz.take.confirm_open', { list: open.join(', ') }) : t('oqz.take.confirm_page_all'), unseen > 0 ? t('oqz.take.confirm_unseen', { n: unseen }) : ''].filter(Boolean).join(' ') })
  }

  if (exam.isPending || result.isPending) return <Loader type="page" />
  if (exam.isError || result.isError) return <ErrorState onRetry={() => { exam.refetch(); result.refetch() }} />
  if (!info && !result.data) return <ErrorState />
  const r = result.data
  if (!running && r && r.status !== 'in_progress') return <Result r={r} />

  if (!running) return (
    <div className="flex flex-col gap-4" data-testid="exam-start">
      <PageHeader title={info?.title ?? r?.title} />
      <Card className="flex flex-col gap-2">
        {info && <p className="text-sm"><Ltr>{info.start_time.slice(0, 16).replace('T', ' ')} – {info.end_time.slice(0, 16).replace('T', ' ')}</Ltr> · {t('oqz.take.minutes', { n: info.duration_minutes })}</p>}
        <ul className="list-disc ps-5 text-sm flex flex-col gap-1">
          <li>{t('oqz.take.rule_once')}</li>
          <li>{t('oqz.take.rule_saved')}</li>
          {info?.require_fullscreen && <li>{t('oqz.take.rule_fullscreen')}</li>}
          {info?.camera && <li>{t('oqz.take.rule_camera')}</li>}
        </ul>
        {info?.state === 'live' || r?.status === 'in_progress'
          ? <Button onClick={start} loading={busy} data-action="start">{r?.status === 'in_progress' ? t('oqz.take.continue') : t('oqz.take.start')}</Button>
          : <p className="text-sm text-content-muted">{t(info?.state === 'ended' ? 'oqz.take.ended' : 'oqz.take.not_open')}</p>}
        <Link to="/student/quiz" className="text-sm text-primary-fg underline">{t('oqz.back')}</Link>
      </Card>
    </div>
  )

  const page = run.page
  return (
    <div className="flex flex-col gap-4" data-testid="exam-run">
      <Card className="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-2">
        <span className="text-sm">{t('oqz.take.time_left')}: <Ltr><strong data-testid="exam-timer">{clock(left)}</strong></Ltr></span>
        {pageLeft !== null && <span className="text-sm">{t('oqz.take.page_left')}: <Ltr><strong data-testid="page-timer">{clock(pageLeft)}</strong></Ltr></span>}
        <span className="text-sm"><Ltr>{page.number} / {page.of}</Ltr></span>
        {info?.camera && <span className="text-xs text-content-muted" data-testid="camera-on">{t('oqz.take.recording')}</span>}
        <span className={`text-xs ${saveState === 'failed' ? 'text-danger font-medium' : 'text-content-muted'}`} role="status" aria-live="polite" data-testid="exam-save" data-state={saveState}>{t(`oqz.take.save_${saveState}`)}</span>
        <Button onClick={askSubmit} loading={busy} data-action="submit">{t('oqz.take.submit')}</Button>
      </Card>
      <div className="relative">
        <Card className={`flex flex-col gap-5 ${away ? 'blur-md pointer-events-none select-none' : ''}`} aria-hidden={away}>
          {page.questions.map((q, i) => {
            const dis = busy || locked.includes(q.id)
            return (
              <fieldset key={q.id} className="flex flex-col gap-2" data-testid="exam-question" data-question={q.id} disabled={dis}>
                <legend className="font-medium" dir="auto"><Ltr>{i + 1}.</Ltr> {q.question} <span className="text-xs text-content-muted">({q.min_marks != null ? t('oqz.marks_range', { min: q.min_marks, max: q.marks }) : t('oqz.marks_n', { n: q.marks })})</span></legend>
                {q.type === 'mcq' && q.options.map((op, k) => (
                  <label key={k} className="flex items-center gap-2"><input type="radio" name={`q${q.id}`} value={LETTERS[k]} checked={given[q.id] === LETTERS[k]} onChange={() => answer(q.id, LETTERS[k])} /><Ltr>{LETTERS[k]}.</Ltr> <span dir="auto">{op}</span></label>
                ))}
                {q.type === 'true_false' && ['true', 'false'].map(v => (
                  <label key={v} className="flex items-center gap-2"><input type="radio" name={`q${q.id}`} value={v} checked={given[q.id] === v} onChange={() => answer(q.id, v)} />{t(`oqz.tf.${v}`)}</label>
                ))}
                {q.type === 'short_answer' && <Input name={`q${q.id}`} aria-label={t('oqz.take.your_answer')} value={given[q.id] ?? ''} onChange={(e) => answer(q.id, e.target.value)} />}
                {locked.includes(q.id) && <p className="text-xs text-content-muted">{t('oqz.take.locked')}</p>}
              </fieldset>
            )
          })}
          <div className="flex justify-between gap-2">
            {page.can_back ? <Button variant="ghost" onClick={() => goTo(page.number - 1)} data-action="prev"><DirIcon icon="prev" className="h-4 w-4" /> {t('oqz.take.prev')}</Button> : <span />}
            {page.number < page.of && <Button variant="secondary" onClick={() => goTo(page.number + 1)} data-action="next">{t('oqz.take.next')} <DirIcon icon="next" className="h-4 w-4" /></Button>}
          </div>
        </Card>
        {away && <div className="absolute inset-0 flex items-center justify-center p-4" data-testid="exam-away">
          <Card className="flex flex-col items-center gap-3 text-center">
            <p className="font-medium">{t('oqz.take.away')}</p>
            <Button onClick={() => { if (run.settings.require_fullscreen && canFullscreen()) enterFullscreen(); else setAway(false) }} data-action="return">{t('oqz.take.return')}</Button>
          </Card>
        </div>}
      </div>
    </div>
  )
}

function Result({ r }) {
  const { t } = useTranslation()
  return (
    <div className="flex flex-col gap-4" data-testid="exam-result">
      <PageHeader title={r.title} />
      <Card className="flex flex-col gap-1">
        {r.status === 'cancelled' ? <p>{t('oqz.take.cancelled')}</p> : !r.visible ? <p data-testid="result-later">{r.result_at ? <>{t('oqz.take.result_at')} <Ltr>{r.result_at.slice(0, 16).replace('T', ' ')}</Ltr></> : t('oqz.take.result_marking')}</p> : <>
          <p>{t('oqz.score')}: <Ltr><strong data-testid="result-score">{r.score} / {r.total_marks}</strong> ({r.percentage}%)</Ltr></p>
          {r.rank && <p data-testid="result-rank">{t('oqz.take.rank', { rank: r.rank, of: r.of })}</p>}
          {r.status === 'submitted' && <p className="text-sm text-content-muted">{t('oqz.take.result_marking')}</p>}
          {r.passed != null && <p className={r.passed ? 'text-primary-fg' : 'text-content-muted'}>{t(r.passed ? 'oqz.take.passed' : 'oqz.failed')}</p>}
        </>}
        <Link to="/student/quiz" className="text-sm text-primary-fg underline">{t('oqz.back')}</Link>
      </Card>
      {r.visible && r.answers?.length > 0 && <Card className="flex flex-col gap-3">
        {r.answers.map((a, i) => (
          <div key={a.id} className="flex flex-col gap-1 text-sm" data-testid="result-answer">
            <p className="font-medium" dir="auto"><Ltr>{i + 1}.</Ltr> {a.question}</p>
            <p>{t('oqz.given')}: <span dir="auto">{a.answer || '–'}</span> · {t('oqz.answer')}: <span dir="auto">{a.type === 'true_false' ? t(`oqz.tf.${a.correct_answer}`) : a.correct_answer}</span> · {t('oqz.got', { n: a.got ?? 0, of: a.marks })}</p>
            {a.explanation && <p className="text-content-muted" dir="auto">{a.explanation}</p>}
          </div>
        ))}
      </Card>}
    </div>
  )
}
