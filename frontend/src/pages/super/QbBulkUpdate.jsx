import FileUpload from '../../components/FileUpload'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useMutation, useQuery } from '@tanstack/react-query'
import { useSearchParams } from 'react-router-dom'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { fmtDate, fmtNumber } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { multipart } from '../../features/students/formData'
import UpdateReview from '../../features/qb/UpdateReview'
import { saveBlob } from '../../features/qb/saveBlob'

const JSON_MAX_MB = 20
const ZIP_MAX_MB = 90
const EXAMPLE = { questions: [
  { id: 10600, correct: 'খ', explanation: 'বায়োমাস নবায়নযোগ্য শক্তির উৎস।', sources: [{ type: 'board' }] },
  { id: 10700, stimulus: 'চিত্রটি দেখো: [[image:circuit.png]]', answers: { 'ক': 'ক-এর উত্তর', 'খ': 'খ-এর উত্তর', 'গ': 'গ-এর উত্তর', 'ঘ': 'ঘ-এর উত্তর' } },
] }

// D391 /super-admin/qb/updates: questions already in the bank, updated from a file
export default function QbBulkUpdate() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const file = params.get('file')
  return (
    <div className="flex flex-col gap-4" data-testid="qb-updates">
      <PageHeader title={t('qbup.title')} />
      {file ? <UpdateReview key={file} id={file} /> : <><Downloads /><Upload onSent={id => setParams({ file: id })} /></>}
    </div>
  )
}

/** QBUP.1: the questions of one import with their ids, the only thing an update file is matched by */
function Downloads() {
  const { t, i18n } = useTranslation()
  const [busy, setBusy] = useState(null)
  const list = useQuery({ queryKey: ['writer', 'imports'], queryFn: () => api.get('/writer/imports').then(r => r.data.data) })
  const n = (v) => fmtNumber(v, i18n.language)
  const get = async (b) => {
    setBusy(b.id)
    try {
      saveBlob((await api.get(`/super/qb/updates/imports/${b.id}/questions.json`, { responseType: 'blob', timeout: 120000 })).data, `questions-${b.id}.json`)
    } catch { useUiStore.getState().addToast(t('qbup.download_failed'), 'error') } finally { setBusy(null) }
  }
  const sent = (list.data ?? []).filter(b => b.counts.imported > 0)
  return (
    <Card>
      <h2 className="font-semibold">{t('qbup.download_title')}</h2>
      <p className="mb-3 text-sm text-content-muted">{t('qbup.download_hint')}</p>
      {list.isPending ? <Loader type="list" /> : list.isError ? <ErrorState onRetry={list.refetch} /> : sent.length === 0 ? <EmptyState title={t('qbup.no_imports')} /> : (
        <ul className="flex flex-col gap-2">
          {sent.map(b => (
            <li key={b.id} data-batch={b.id} className="flex flex-wrap items-center justify-between gap-2 rounded-token [border:1px_solid_var(--line)] p-3">
              <span className="min-w-0 break-words text-sm" dir="auto">
                <strong className="font-medium">{b.files.map(f => f.name).join(', ')}</strong>
                <span className="block text-xs text-content-muted">{b.created_at && fmtDate(b.created_at, i18n.language)} · {t('qbup.questions', { n: n(b.counts.imported) })}</span>
              </span>
              <Button variant="secondary" loading={busy === b.id} disabled={busy !== null} onClick={() => get(b)}>{t('qbup.download')}</Button>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}

/** QBUP.2: the file itself; it is only read here, the next page shows what it would change */
function Upload({ onSent }) {
  const { t, i18n } = useTranslation()
  const [file, setFile] = useState(null)
  const [sent, setSent] = useState(0)
  const n = (v) => fmtNumber(v, i18n.language)
  const tooBig = file && file.size > (/\.zip$/i.test(file.name) ? ZIP_MAX_MB : JSON_MAX_MB) * 1048576
  const send = useMutation({
    mutationFn: () => {
      setSent(0)
      const fd = new FormData()
      fd.append('file', file)
      return api.post('/super/qb/updates', fd, { ...multipart, timeout: 0, onUploadProgress: e => e.total && setSent(Math.round(e.loaded / e.total * 100)) }).then(r => r.data.data)
    },
    onSuccess: (data) => onSent(data.id),
  })
  return (
    <Card>
      <h2 className="font-semibold">{t('qbup.upload_title')}</h2>
      <form className="mt-2 flex flex-col gap-3" onSubmit={e => { e.preventDefault(); send.mutate() }}>
        <p className="text-sm">{t('qbup.upload_hint')}</p>
        <FileUpload name="file" maxSize={null} accept=".json,.zip,application/json,application/zip" value={file} onChange={f => { setFile(f); send.reset() }} working={send.isPending ? file?.name : null} />
        {tooBig && <p className="text-sm text-red-600" role="alert">{t('qbup.too_big', { json: n(JSON_MAX_MB), zip: n(ZIP_MAX_MB) })}</p>}
        {send.isPending && <p className="text-sm" role="status">{sent < 100 ? t('qbi.zip_sending', { percent: n(sent) }) : t('qbup.reading')}</p>}
        {send.isError && <p className="text-sm text-red-600" role="alert">{Object.values(send.error?.response?.data?.errors ?? {})[0]?.[0] ?? send.error?.response?.data?.message ?? t('qbi.failed')}</p>}
        <div className="flex flex-wrap gap-2">
          <Button type="submit" loading={send.isPending} disabled={!file || tooBig}>{t('qbup.look')}</Button>
          <Button variant="ghost" onClick={() => saveBlob(new Blob([JSON.stringify(EXAMPLE, null, 2)], { type: 'application/json' }), 'question-update-example.json')}>{t('qbup.example')}</Button>
        </div>
      </form>
      <h3 className="mt-4 text-sm font-semibold">{t('qbup.format')}</h3>
      <dl className="mt-1 grid gap-x-3 gap-y-1 text-sm sm:grid-cols-[auto_1fr]">
        {['id', 'stimulus', 'answers', 'correct', 'explanation', 'sources'].map(k => <div key={k} className="contents"><dt><code dir="ltr">{k}</code></dt><dd className="text-content-muted">{t(`qbup.format_of.${k}`)}</dd></div>)}
      </dl>
      <p className="mt-2 text-sm text-content-muted">{t('qbup.format_rest')} <code dir="ltr">[[image:circuit.png]]</code></p>
    </Card>
  )
}
