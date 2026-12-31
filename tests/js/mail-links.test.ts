import test from 'node:test'
import assert from 'node:assert/strict'
import { mailTextParts } from '../../components/ui/mail-links.ts'

test('web links and email addresses are clickable and punctuation stays text', () => {
 const parts = mailTextParts('Open (https://example.test/admin/42). Email rep@example.test or www.example.test.')
 assert.deepEqual(parts.filter(p=>p.href).map(p=>p.href), ['https://example.test/admin/42','mailto:rep@example.test','https://www.example.test'])
 assert.equal(parts.map(p=>p.text).join(''), 'Open (https://example.test/admin/42). Email rep@example.test or www.example.test.')
})
test('script and data URLs remain text and no HTML is interpreted', () => {
 const parts = mailTextParts('<img src=x> javascript:alert(1) data:text/html,abc')
 assert.equal(parts.some(p=>p.href),false)
})
