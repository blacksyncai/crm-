export type MailTextPart = { text: string; href?: string }

/** Plain text stays text; only explicit web URLs and email addresses become links. */
export function mailTextParts(text: string): MailTextPart[] {
  const parts: MailTextPart[] = []
  const pattern = /\b(?:https?:\/\/|www\.)[^\s<>"']+|\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/gi
  let offset = 0
  for (const match of text.matchAll(pattern)) {
    const start = match.index!
    if (start > offset) parts.push({ text: text.slice(offset, start) })
    let label = match[0].replace(/[.,;!?]+$/, '')
    while (label.endsWith(')') && (label.match(/\)/g)?.length ?? 0) > (label.match(/\(/g)?.length ?? 0)) label = label.slice(0, -1)
    const href = /^www\./i.test(label) ? `https://${label}` : /^https?:/i.test(label) ? label : `mailto:${label}`
    try {
      const url = new URL(href)
      parts.push(['http:', 'https:', 'mailto:'].includes(url.protocol) && !url.username && !url.password ? { text: label, href } : { text: label })
    } catch { parts.push({ text: label }) }
    offset = start + label.length
  }
  if (offset < text.length) parts.push({ text: text.slice(offset) })
  return parts
}
