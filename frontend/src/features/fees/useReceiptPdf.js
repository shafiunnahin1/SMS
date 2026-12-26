import { usePrint } from '../../hooks/usePrint'

// The receipt PDF needs the Bearer header, so it goes through usePrint (blob → object URL; no token in a URL).
// D325 RCT.1: the PDF button DOWNLOADS the file (no new tab); copies=2 = "with office copy" (A4 landscape, two A5 halves)
export function useReceiptPdf() {
  const { download, loading } = usePrint()
  // D302: colour by default; bw = black-and-white (D330 RCT.6: the receipt screen asks for black-and-white unless colour is chosen)
  const open = (id, bw = false, copies = 1, receiptNo = null) => {
    const params = { ...(bw ? { print: 'bw' } : {}), ...(copies === 2 ? { copies: '2' } : {}) }
    return download(`/fees/receipt/${id}`, `${receiptNo ?? `receipt-${id}`}.pdf`, params)
  }
  return { open, loading }
}
