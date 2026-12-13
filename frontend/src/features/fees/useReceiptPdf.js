import { usePrint } from '../../hooks/usePrint'

// The receipt PDF needs the Bearer header, so it goes through usePrint (blob → object URL; no token in a URL)
export function useReceiptPdf() {
  const { preview, loading } = usePrint()
  // D302: colour by default; bw = black-and-white
  return { open: (id, bw = false) => preview(`/fees/receipt/${id}${bw ? '?print=bw' : ''}`), loading }
}
