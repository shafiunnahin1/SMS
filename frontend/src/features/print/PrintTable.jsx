import { useTranslation } from 'react-i18next'

// D360 (2), owner 2026-12-27: a list that shows as lines on the screen goes on paper as a table (the Print / PDF / JPG / Share bar
// appears because of it). It is never seen on the screen; mark the screen's own list and forms data-noprint. A cell that is empty
// shows a dash; `caption` says what the list is of (the tab, the hostel, the date).
export default function PrintTable({ caption, head, rows, foot }) {
  const { t } = useTranslation()
  if (!rows?.length) return null
  return (
    <div className="hidden mb-4" data-print-table data-testid="print-table">
      <table className="w-full text-sm">
        <caption className="pb-2 text-start font-semibold">{caption}</caption>
        <thead><tr>{[t('page_print.no'), ...head].map((h, i) => <th key={i} scope="col" className="px-2 py-1 text-start font-medium">{h}</th>)}</tr></thead>
        <tbody>{rows.map((r, i) => <tr key={i}>{[i + 1, ...r].map((c, j) => <td key={j} className="px-2 py-1" dir="auto">{c === null || c === undefined || c === '' ? '—' : c}</td>)}</tr>)}</tbody>
      </table>
      {foot && <p className="pt-2 text-sm font-semibold">{foot}</p>}
    </div>
  )
}
