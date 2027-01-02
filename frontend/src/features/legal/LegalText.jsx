// The blocks of a legal text (renderLegal.js) as React elements: no HTML from the text itself ever reaches the page.
export default function LegalText({ blocks }) {
  return blocks.map((b, n) => b.type === 'h1' ? <h1 key={n} className="text-2xl font-semibold" dir="auto">{b.text}</h1>
    : b.type === 'h2' ? <h2 key={n} className="text-lg font-semibold mt-2" dir="auto">{b.text}</h2>
    : b.type === 'ul' ? <ul key={n} className="list-disc ps-6 flex flex-col gap-1">{b.items.map((it, k) => <li key={k} dir="auto">{it}</li>)}</ul>
    : <p key={n} className="leading-relaxed" dir="auto">{b.text}</p>)
}
