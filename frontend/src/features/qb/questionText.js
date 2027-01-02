// The text of a question as a list shows it: a gap with its hint beside it; the passage without the parts that are drawn below it
export function questionTextWithGapHints(text, items = []) {
  const gaps = items.filter(item => item.item_type === 'gap')
  let index = 0
  return String(text ?? '').replace(/\([a-z]+\)\s*(?:_+|—)/gi, blank => {
    const hint = gaps[index++]?.prompt_json?.hint?.trim()
    const token = `${blank.match(/^\([a-z]+\)/i)?.[0] ?? blank} ━━━━`
    return hint ? `${token} (${hint})` : token
  })
}

export function questionTextWithoutRepeatedParts(question, structure) {
  let text = String(question.question_text ?? '')
  if (!['passage', 'passage_mcq'].includes(structure)) return text
  const repeatedParts = [
    ...(question.stimuli ?? []).filter(stimulus => stimulus.label !== 'word_box').map(stimulus => stimulus.content_text),
    ...(question.items ?? []).map(item => item.prompt_text),
  ].map(value => String(value ?? '').trim()).filter(Boolean)
  if (!repeatedParts.some(part => text.includes(part))) return text
  for (const part of repeatedParts) text = text.replaceAll(part, ' ')
  return text.replace(/\s{2,}/g, ' ').trim()
}
