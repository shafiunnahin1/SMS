import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useInfiniteQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import Button from '../../components/Button'

const rowsOf = (d) => (Array.isArray(d) ? d : (d?.data ?? []))

/**
 * A list the server sends in pages: the first page as before, "show more" brings the next one and "show all" the rest (100 at a time).
 * `meta.total` says how many there are; a list without it is whole already. The print has the rows that are on the screen.
 */
export function useMoreRows(key, url, params) {
  const [all, setAll] = useState(false)
  const q = useInfiniteQuery({
    queryKey: [...key, all ? 'all' : 'pages'], initialPageParam: 1, placeholderData: (old, last) => (last?.queryKey.slice(0, -1).join() === key.join() ? old : undefined),
    queryFn: ({ pageParam }) => api.get(url, { params: all || pageParam > 1 ? { ...params, ...(all ? { per_page: 100 } : {}), page: pageParam } : params })
      .then(r => ({ rows: rowsOf(r.data.data), total: r.data.meta?.total ?? 0 })),
    getNextPageParam: (last, pages) => (last.rows.length && pages.reduce((n, p) => n + p.rows.length, 0) < last.total ? pages.length + 1 : undefined),
  })
  const loaded = q.data?.pages.length   // a quick answer may never show isFetching, so the next page is asked for by the count too
  const { hasNextPage, isFetching, isError, fetchNextPage } = q
  useEffect(() => { if (all && hasNextPage && !isFetching && !isError) fetchNextPage() }, [all, loaded, hasNextPage, isFetching, isError, fetchNextPage])
  const rows = (q.data?.pages ?? []).flatMap(p => p.rows)
  return { ...q, rows, total: Math.max(rows.length, q.data?.pages.at(-1)?.total ?? 0), showAll: () => { if (all) fetchNextPage(); else setAll(true) } }
}

export default function MoreRows({ list }) {
  const { t } = useTranslation()
  if (list.rows.length >= list.total) return null
  return (
    <div className="flex flex-wrap items-center gap-2 pt-3 text-sm" data-testid="more-rows">
      <span className="text-content-muted">{t('common.rows_shown', { n: list.rows.length, total: list.total })}</span>
      <Button variant="secondary" loading={list.isFetching} onClick={() => list.fetchNextPage()} data-action="more">{t('common.show_more')}</Button>
      <Button variant="ghost" loading={list.isFetching} onClick={list.showAll} data-action="show-all">{t('common.show_all', { n: list.total })}</Button>
    </div>
  )
}
