import { useTranslation } from 'react-i18next'
import Card from '../../components/Card'
import { Input } from '../../components/FormField'
import { fmtDate, fmtTime } from '../../i18n/format'

// CONT.1: the one place of the institution's names, inside the general settings form. Only the real admin writes here (the server checks);
// a person who works on the page by a tick sees the names. The last changes stand below: who, when, from what to what.
export default function InstitutionNameFields({ register, errors, data, canRename }) {
  const { t, i18n } = useTranslation()
  const field = (key, extra = {}) => <Input label={t(`inst_name.${key}`)} maxLength={150} disabled={!canRename} error={errors[key]?.message} {...extra} {...register(key, { disabled: !canRename })} />
  return (
    <Card className="grid gap-3 sm:grid-cols-2" data-testid="institution-names">
      <h2 className="font-semibold sm:col-span-2">{t('inst_name.title')}</h2>
      <p className="text-sm text-content-muted sm:col-span-2">{t(canRename ? 'inst_name.hint' : 'inst_name.admin_only')}</p>
      {field('name', { required: true })}
      {field('name_en', { dir: 'ltr', required: Boolean(data.name_en) })}
      {data.alt_name_locale === 'ar' && field('name_ar', { dir: 'rtl' })}
      {data.name_log?.length > 0 && (
        <div className="flex flex-col gap-1 text-sm sm:col-span-2" data-testid="institution-name-log">
          <h3 className="font-medium">{t('inst_name.log')}</h3>
          <ul className="flex flex-col gap-1">
            {data.name_log.map(l => Object.keys(l.new).map(k => (
              <li key={`${l.id}-${k}`} className="text-content-muted">{fmtDate(l.at, i18n.language)}, {fmtTime(l.at, i18n.language)} · {l.by ?? '—'} · {t(`inst_name.${k}`)}: <span dir="auto">{l.old[k] ?? '—'}</span> → <span dir="auto" className="text-content">{l.new[k] ?? '—'}</span></li>
            )))}
          </ul>
        </div>
      )}
    </Card>
  )
}
