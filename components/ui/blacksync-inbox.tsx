'use client'

/*
 * The CRM inbox: Gmail conversations with CRM context, built on the
 * shadcn-studio email application layout (mailboxes · list · reader).
 * Data and every action go through the CRM's own mail endpoints.
 */
import { mailTextParts } from './mail-links'
import { format, formatDistanceToNowStrict, isThisYear, isToday, isYesterday } from 'date-fns'
import {
  AlertCircleIcon,
  ArchiveIcon,
  ArrowDownUpIcon,
  Building2Icon,
  CalendarIcon,
  CheckIcon,
  ChevronDownIcon,
  ChevronLeftIcon,
  ClockIcon,
  FileIcon,
  ForwardIcon,
  HeadphonesIcon,
  InboxIcon,
  ListChecksIcon,
  Loader2Icon,
  MailIcon,
  MailOpenIcon,
  MenuIcon,
  MessageSquareReplyIcon,
  MoreVerticalIcon,
  PaperclipIcon,
  PhoneIcon,
  PlusIcon,
  RefreshCwIcon,
  ReplyAllIcon,
  ReplyIcon,
  SearchIcon,
  SendIcon,
  SlidersHorizontalIcon,
  SparklesIcon,
  BotIcon,
  XIcon
} from 'lucide-react'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { cn } from '@/lib/utils'
import {
  Avatar,
  AvatarFallback,
  Badge,
  Button,
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
  Input,
  InputGroup,
  InputGroupAddon,
  InputGroupInput,
  Popover,
  PopoverContent,
  PopoverTrigger,
  ResizableHandle,
  ResizablePanel,
  ResizablePanelGroup,
  ScrollArea,
  Separator,
  Sheet,
  SheetContent,
  SheetDescription,
  SheetTitle,
  Tabs,
  TabsList,
  TabsTrigger,
  Textarea,
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger
} from '@/components/ui/mail-primitives'

/* ---------- Types: the shapes CommunicationCenterController returns ---------- */

export type MailView = 'all' | 'needs_reply' | 'jarvis' | 'waiting' | 'unread' | 'drafts' | 'archived'

export type JarvisDraft = { id: number; to: string; toName: string; lead: string; leadUrl: string | null; subject: string; body: string; why: string; date: string | null }

export type ThreadSummary = {
  id: number
  accountId: number
  from: string
  fromEmail: string
  to: string[]
  subject: string
  preview: string
  date: string | null
  isRead: boolean
  folders: string[]
  hasAttachments: boolean
  company: string | null
  needsReview: boolean
  promotional: boolean
  automated?: boolean
}

export type ThreadMessage = {
  id: number
  from: string
  fromEmail: string
  to: string[]
  cc: string[]
  date: string | null
  body: string
  html?: string
  isFromMe: boolean
  attachments: { name: string; size: number | null; url: string }[]
}

export type Thread = {
  formattingPending?: boolean
  id: number
  accountId: number
  account: string
  gmail: boolean
  subject: string
  isRead: boolean
  folders: string[]
  messages: ThreadMessage[]
  context: { id: number; name: string; url: string; scheduleUrl: string } | null
  suggestions: { id: number; title: string; reason: string; confidence: number; due: string | null; status: string }[]
  reply: { to: string; subject: string; forwardSubject: string; cc: string; quote: string; draft: { to: string; cc: string; body: string } }
}

export type MailAccount = {
  id: number
  address: string
  provider: string
  status: string
  error: string | null
  importing: boolean
  signature: string
  messages: number
  syncUrl: string
  progressUrl: string
  signatureUrl: string
}

export type InboxData = {
  threads: ThreadSummary[]
  page: number
  hasMore: boolean
  total: number
  jarvisDrafts?: JarvisDraft[]
  openDraft?: number | null
  view: MailView
  filters: Partial<Record<'organization' | 'account' | 'q' | 'industry' | 'pipeline' | 'stage' | 'source', string | number>>
  selected: Thread | null
  compose: 'new' | 'reply' | 'reply_all' | 'forward' | 'edit_draft' | null
  organization: { id: number; name: string } | null
  accounts: MailAccount[]
  unread: number
  options: {
    industries: { id: number | string; name: string }[]
    pipelines: { id: number; name: string }[]
    sources: { id: number; label: string }[]
  }
  can: { edit: boolean; ai: boolean }
  urls: Record<
    'inbox' | 'thread' | 'compose' | 'modify' | 'analyze' | 'draft' | 'suggestion' | 'jarvisDraft' | 'jarvisDismiss' | 'connectGoogle' | 'accounts' | 'followUps' | 'calls' | 'calendar' | 'tasks' | 'ai' | 'support',
    string
  >
}

type Intent = 'new' | 'reply' | 'reply_all' | 'forward' | 'edit_draft'

/* ---------- Helpers ---------- */

const VIEWS: { id: MailView; label: string; icon: typeof InboxIcon; hint: string }[] = [
  { id: 'all', label: 'All mail', icon: InboxIcon, hint: 'Every conversation, newest first' },
  { id: 'needs_reply', label: 'Needs reply', icon: MessageSquareReplyIcon, hint: 'Contacts waiting on you' },
  { id: 'jarvis', label: 'Jarvis drafts', icon: SparklesIcon, hint: 'Emails Jarvis wrote, waiting for your OK. Nothing sends until you approve it.' },
  { id: 'waiting', label: 'Awaiting response', icon: ClockIcon, hint: 'You wrote last' },
  { id: 'unread', label: 'Unread', icon: MailIcon, hint: 'Not opened yet' },
  { id: 'drafts', label: 'Drafts', icon: FileIcon, hint: 'Saved to Gmail Drafts' },
  { id: 'archived', label: 'Archived', icon: ArchiveIcon, hint: 'Out of the inbox' }
]

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''

async function api<T>(method: 'GET' | 'POST' | 'PUT', url: string, body?: Record<string, unknown>): Promise<T> {
  const response = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: body ? JSON.stringify(body) : undefined
  })
  const data = await response.json().catch(() => ({}))
  if (!response.ok) {
    const errors = (data as { errors?: Record<string, string[]> }).errors
    throw new Error((errors && Object.values(errors)[0]?.[0]) || (data as { message?: string }).message || 'Something went wrong. Please try again.')
  }

  return data as T
}

const withId = (template: string, id: number) => template.replace('__ID__', String(id))

const initials = (name: string) =>
  name
    .replace(/[^\p{L}\p{N} ]/gu, ' ')
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map(part => part[0]?.toUpperCase())
    .join('') || '?'

const hue = (seed: string) => [...seed].reduce((total, char) => (total * 31 + char.charCodeAt(0)) % 360, 7)

const listDate = (iso: string | null) => {
  if (!iso) return ''
  const date = new Date(iso)
  if (Date.now() - date.getTime() < 60_000) return 'Just now'
  if (isToday(date)) return format(date, 'h:mm a')
  if (isYesterday(date)) return 'Yesterday'

  return format(date, isThisYear(date) ? 'MMM d' : 'MMM d, yyyy')
}

const fullDate = (iso: string | null) => {
  if (!iso) return ''
  const date = new Date(iso)

  return `${format(date, isThisYear(date) ? 'EEE, MMM d · h:mm a' : 'MMM d, yyyy · h:mm a')} (${formatDistanceToNowStrict(date, { addSuffix: true })})`
}

const fileSize = (bytes: number | null) => (bytes == null ? '' : bytes > 1_048_576 ? `${(bytes / 1_048_576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`)

const uuid = () =>
  typeof crypto !== 'undefined' && 'randomUUID' in crypto
    ? crypto.randomUUID()
    : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
        const r = (Math.random() * 16) | 0
        return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16)
      })

function PersonAvatar({ name, email, size = 'default', className }: { name: string; email: string; size?: 'default' | 'sm' | 'lg'; className?: string }) {
  const h = hue(email || name)

  return (
    <Avatar size={size} className={className}>
      <AvatarFallback style={{ background: `hsl(${h} 55% 88%)`, color: `hsl(${h} 45% 28%)` }}>{initials(name)}</AvatarFallback>
    </Avatar>
  )
}

function IconAction({ label, onClick, disabled, children, className }: { label: string; onClick?: () => void; disabled?: boolean; children: React.ReactNode; className?: string }) {
  return (
    <Tooltip>
      <TooltipTrigger render={<Button variant='ghost' size='icon' aria-label={label} disabled={disabled} onClick={onClick} className={className} />}>{children}</TooltipTrigger>
      <TooltipContent>{label}</TooltipContent>
    </Tooltip>
  )
}

/* ---------- Composer ---------- */

type Draft = { intent: Intent; accountId: number; to: string; cc: string; subject: string; body: string; showCc: boolean; jarvis?: JarvisDraft }

function draftFor(intent: Intent, thread: Thread | null, accounts: MailAccount[], signature: (id: number) => string): Draft {
  const accountId = thread?.accountId ?? accounts.find(a => a.provider === 'google')?.id ?? accounts[0]?.id ?? 0
  const sig = signature(accountId)
  const tail = sig ? `\n\n${sig}` : ''
  if (!thread || intent === 'new') return { intent: 'new', accountId, to: '', cc: '', subject: '', body: tail, showCc: false }
  if (intent === 'edit_draft') return { intent, accountId, to: thread.reply.draft.to, cc: thread.reply.draft.cc, subject: thread.subject, body: thread.reply.draft.body, showCc: !!thread.reply.draft.cc }
  if (intent === 'forward') return { intent, accountId, to: '', cc: '', subject: thread.reply.forwardSubject, body: `${tail}${thread.reply.quote}`, showCc: false }

  return { intent, accountId, to: thread.reply.to, cc: intent === 'reply_all' ? thread.reply.cc : '', subject: thread.reply.subject, body: tail, showCc: intent === 'reply_all' && !!thread.reply.cc }
}

function Composer({
  draft,
  setDraft,
  thread,
  data,
  onDone,
  onCancel,
  compact
}: {
  draft: Draft
  setDraft: (d: Draft) => void
  thread: Thread | null
  data: InboxData
  onDone: (message: string, action: 'send' | 'draft') => void
  onCancel?: () => void
  compact?: boolean
}) {
  const [busy, setBusy] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [note, setNote] = useState<string | null>(null)
  const [confirming, setConfirming] = useState(false)
  const requestId = useRef(uuid())
  const gmailAccounts = data.accounts.filter(a => a.provider === 'google')
  const canSend = data.can.edit && gmailAccounts.length > 0
  const valid = /\S+@\S+\.\S+/.test(draft.to) && draft.subject.trim() !== '' && draft.body.trim() !== ''

  useEffect(() => setConfirming(false), [draft.to, draft.cc, draft.subject, draft.body])

  const submit = async (action: 'send' | 'draft') => {
    if (action === 'send' && !confirming) {
      setConfirming(true)
      return
    }
    setBusy(action)
    setError(null)
    try {
      const result = await api<{ message: string }>('POST', data.urls.compose, {
        account_id: draft.accountId,
        request_id: requestId.current,
        to: draft.to.trim(),
        cc: draft.cc,
        subject: draft.subject,
        body: draft.body,
        format: 'plain',
        action,
        intent: draft.intent,
        reply_link_id: thread && draft.intent !== 'new' && draft.intent !== 'forward' ? thread.id : undefined,
        confirmed: action === 'send' ? 1 : undefined,
        jarvis_draft_id: draft.jarvis?.id
      })
      requestId.current = uuid()
      onDone(result.message, action)
    } catch (e) {
      setError((e as Error).message)
      requestId.current = uuid()
    } finally {
      setBusy(null)
      setConfirming(false)
    }
  }

  const aiDraft = async (mode: 'reply' | 'shorten' | 'improve' | 'tone') => {
    if (!thread) return
    setBusy(mode)
    setError(null)
    try {
      const result = await api<{ body: string; message: string }>('POST', withId(data.urls.draft, thread.id), { mode, body: draft.body, tone: mode === 'tone' ? 'friendly' : 'professional' })
      const quote = draft.intent === 'forward' ? thread.reply.quote : ''
      setDraft({ ...draft, body: result.body + quote })
      setNote(result.message)
    } catch (e) {
      setError((e as Error).message)
    } finally {
      setBusy(null)
    }
  }

  if (!canSend) {
    return (
      <div className='text-muted-foreground rounded-xl border border-dashed border-border p-4 text-sm'>
        {data.can.edit ? (
          <>
            Connect Gmail to write emails here.{' '}
            <a className='text-foreground font-medium underline' href={data.urls.connectGoogle} target='_top'>
              Connect Gmail
            </a>
          </>
        ) : (
          'You can read these conversations. Ask an admin for permission to send email.'
        )}
      </div>
    )
  }

  const field = 'h-9 border-0 bg-transparent px-0 shadow-none focus-visible:ring-0'

  return (
    <form
      onSubmit={e => {
        e.preventDefault()
        submit('send')
      }}
      className={cn('bg-background flex min-h-0 flex-col overflow-hidden rounded-xl border border-border shadow-sm', !compact && 'flex-1')}
    >
      <div className='divide-border divide-y px-3'>
        {gmailAccounts.length > 1 && draft.intent === 'new' && (
          <label className='flex items-center gap-2 text-sm'>
            <span className='text-muted-foreground w-14 shrink-0'>From</span>
            <select className={cn(field, 'w-full outline-none')} value={draft.accountId} onChange={e => setDraft({ ...draft, accountId: Number(e.target.value) })}>
              {gmailAccounts.map(a => (
                <option key={a.id} value={a.id}>
                  {a.address}
                </option>
              ))}
            </select>
          </label>
        )}
        <label className='flex items-center gap-2 text-sm'>
          <span className='text-muted-foreground w-14 shrink-0'>To</span>
          <Input className={field} type='email' required value={draft.to} onChange={e => setDraft({ ...draft, to: e.target.value })} placeholder='name@company.com' />
          {!draft.showCc && (
            <button type='button' className='text-muted-foreground hover:text-foreground cursor-pointer text-xs' onClick={() => setDraft({ ...draft, showCc: true })}>
              Cc
            </button>
          )}
        </label>
        {draft.showCc && (
          <label className='flex items-center gap-2 text-sm'>
            <span className='text-muted-foreground w-14 shrink-0'>Cc</span>
            <Input className={field} value={draft.cc} onChange={e => setDraft({ ...draft, cc: e.target.value })} placeholder='Separate addresses with commas' />
          </label>
        )}
        {(!compact || draft.intent === 'new' || draft.intent === 'forward') && (
          <label className='flex items-center gap-2 text-sm'>
            <span className='text-muted-foreground w-14 shrink-0'>Subject</span>
            <Input className={field} required maxLength={255} value={draft.subject} onChange={e => setDraft({ ...draft, subject: e.target.value })} />
          </label>
        )}
      </div>
      <Textarea
        className={cn('flex-1 resize-none rounded-none border-0 border-t border-border bg-transparent px-3 py-3 shadow-none focus-visible:ring-0', compact ? 'max-h-60 min-h-28' : 'min-h-64')}
        placeholder={thread && draft.intent !== 'new' ? `Write your reply to ${thread.messages.at(-1)?.from ?? 'them'}…` : 'Write your message…'}
        value={draft.body}
        maxLength={50000}
        onChange={e => setDraft({ ...draft, body: e.target.value })}
      />
      {(error || note) && <p className={cn('px-3 pb-2 text-xs', error ? 'text-destructive' : 'text-muted-foreground')}>{error ?? note}</p>}
      <div className='flex flex-wrap items-center gap-1.5 border-t border-border px-2 py-2'>
        {thread && data.can.ai && (
          <DropdownMenu>
            <DropdownMenuTrigger render={<Button type='button' variant='ghost' size='sm' disabled={!!busy} />}>
              {busy && !['send', 'draft'].includes(busy) ? <Loader2Icon className='animate-spin' /> : <SparklesIcon />}
              Write with AI
              <ChevronDownIcon className='opacity-60' />
            </DropdownMenuTrigger>
            <DropdownMenuContent align='start'>
              <DropdownMenuItem onClick={() => aiDraft('reply')}>Draft a reply</DropdownMenuItem>
              <DropdownMenuItem onClick={() => aiDraft('improve')}>Improve wording</DropdownMenuItem>
              <DropdownMenuItem onClick={() => aiDraft('shorten')}>Make it shorter</DropdownMenuItem>
              <DropdownMenuItem onClick={() => aiDraft('tone')}>Friendlier tone</DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        )}
        <span className='text-muted-foreground mr-auto hidden truncate text-xs sm:block'>
          {confirming ? `Send to ${draft.to}${draft.cc ? ` + ${draft.cc.split(',').filter(Boolean).length} cc` : ''}?` : `From ${data.accounts.find(a => a.id === draft.accountId)?.address ?? ''}`}
        </span>
        {onCancel && (
          <Button type='button' variant='ghost' size='sm' onClick={onCancel} disabled={!!busy}>
            Discard
          </Button>
        )}
        <Button type='button' variant='outline' size='sm' disabled={!!busy || !draft.to || !draft.subject} onClick={() => submit('draft')}>
          {busy === 'draft' && <Loader2Icon className='animate-spin' />}
          Save draft
        </Button>
        <Button type='submit' size='sm' disabled={!!busy || !valid} className={cn('min-w-24', confirming && 'bg-emerald-600 text-white hover:bg-emerald-600/90')}>
          {busy === 'send' ? <Loader2Icon className='animate-spin' /> : confirming ? <CheckIcon /> : <SendIcon />}
          {confirming ? 'Confirm send' : 'Send'}
        </Button>
      </div>
    </form>
  )
}

/* ---------- Reader ---------- */

const FRAME_CSS = `html,body{margin:0;padding:0;background:#fff;color:#1f2328}
body{font:14px/1.55 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;overflow-wrap:anywhere;padding:2px 2px 6px}
a{color:#0b57d0}img{max-width:100%;height:auto}table{max-width:100%!important}pre{white-space:pre-wrap}
blockquote{margin:8px 0;padding-left:12px;border-left:3px solid #d0d7de;color:#57606a}
body.fold .gmail_quote,body.fold blockquote[type=cite],body.fold .yahoo_quoted,body.fold #divRplyFwdMsg,body.fold #divRplyFwdMsg~*{display:none!important}`

/** One email as the sender wrote it: sandboxed (no scripts), links open in a new tab. */
function EmailFrame({ html }: { html: string }) {
  const ref = useRef<HTMLIFrameElement>(null)
  const resizeObserver = useRef<ResizeObserver | null>(null)
  useEffect(() => () => resizeObserver.current?.disconnect(), [])
  const [height, setHeight] = useState(60)
  const [fold, setFold] = useState(true)
  const [quoted, setQuoted] = useState(false)
  const doc = useMemo(
    () => `<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src https: http: data:; style-src 'unsafe-inline'; font-src https: data:"><base target="_blank"><style>${FRAME_CSS}</style></head><body>${html}</body></html>`,
    [html]
  )
  const measure = useCallback(() => {
    const body = ref.current?.contentDocument?.body
    if (body) setHeight(Math.min(Math.max(body.scrollHeight + 4, 40), 20000))
  }, [])
  const onLoad = () => {
    const d = ref.current?.contentDocument
    if (!d) return
    d.body.classList.toggle('fold', fold)
    setQuoted(!!d.querySelector('.gmail_quote,blockquote[type=cite],.yahoo_quoted,#divRplyFwdMsg'))
    d.querySelectorAll('img').forEach(img => img.addEventListener('load', measure))
    resizeObserver.current?.disconnect()
    resizeObserver.current = new ResizeObserver(measure)
    resizeObserver.current.observe(d.body)
    measure()
  }
  useEffect(() => {
    const d = ref.current?.contentDocument
    if (d?.body) { d.body.classList.toggle('fold', fold); measure() }
  }, [fold, measure])
  return (
    <div>
      <div className='overflow-hidden rounded-lg bg-white'>
        <iframe ref={ref} title='Email' srcDoc={doc} onLoad={onLoad} sandbox='allow-same-origin allow-popups allow-popups-to-escape-sandbox' className='block w-full border-0' style={{ height }} />
      </div>
      {quoted && (
        <button type='button' onClick={() => setFold(!fold)} className='text-muted-foreground hover:bg-muted mt-1 rounded-md border border-border px-2 py-0.5 text-xs' aria-label={fold ? 'Show quoted text' : 'Hide quoted text'}>
          {fold ? '··· Show quoted text' : 'Hide quoted text'}
        </button>
      )}
    </div>
  )
}

function MessageCard({ message, expanded, onToggle }: { message: ThreadMessage; expanded: boolean; onToggle: () => void }) {
  return (
    <article className={cn('rounded-xl border border-border transition-colors', expanded ? 'bg-background' : 'bg-muted/40 hover:bg-muted/70')}>
      <button type='button' onClick={onToggle} className='flex w-full cursor-pointer items-start gap-3 p-3 text-left'>
        <PersonAvatar name={message.from} email={message.fromEmail} className='size-9' />
        <div className='min-w-0 flex-1'>
          <div className='flex items-baseline justify-between gap-2'>
            <span className='truncate text-sm font-semibold'>{message.isFromMe ? `${message.from} (you)` : message.from}</span>
            <span className='text-muted-foreground shrink-0 text-xs'>{expanded ? fullDate(message.date) : listDate(message.date)}</span>
          </div>
          {expanded ? (
            <p className='text-muted-foreground truncate text-xs'>
              {message.fromEmail}
              {message.to.length > 0 && <> → {message.to.join(', ')}</>}
              {message.cc.length > 0 && <> · cc {message.cc.join(', ')}</>}
            </p>
          ) : (
            <p className='text-muted-foreground line-clamp-1 text-xs'>{message.body.replace(/\s+/g, ' ')}</p>
          )}
        </div>
      </button>
      {expanded && (
        <div className='px-3 pb-4 sm:pl-15'>
          {message.html ? <EmailFrame html={message.html} /> : <div className='text-foreground/90 text-sm leading-relaxed break-words whitespace-pre-wrap'>{message.body ? mailTextParts(message.body).map((part,index) => part.href ? <a key={index} href={part.href} target='_blank' rel='noopener noreferrer' className='underline break-all'>{part.text}</a> : <span key={index}>{part.text}</span>) : <span className='text-muted-foreground italic'>No text content.</span>}</div>}
          {message.attachments.length > 0 && (
            <div className='mt-3 flex flex-wrap gap-2'>
              {message.attachments.map(file => (
                <a key={file.url} href={file.url} className='hover:bg-muted flex max-w-64 items-center gap-2 rounded-lg border border-border px-2.5 py-1.5 text-xs'>
                  <PaperclipIcon className='text-muted-foreground size-3.5 shrink-0' />
                  <span className='truncate font-medium'>{file.name}</span>
                  <span className='text-muted-foreground shrink-0'>{fileSize(file.size)}</span>
                </a>
              ))}
            </div>
          )}
        </div>
      )}
    </article>
  )
}

function Reader({
  thread,
  loading,
  data,
  onModify,
  onCompose,
  onBack,
  onRefresh,
  notify,
  initialIntent
}: {
  thread: Thread | null
  loading: boolean
  data: InboxData
  onModify: (thread: Thread, action: 'read' | 'unread' | 'archive') => Promise<void>
  onCompose: (intent: Intent) => void
  onBack?: () => void
  onRefresh: () => void
  notify: (message: string, error?: boolean) => void
  initialIntent: Intent | null
}) {
  const [expanded, setExpanded] = useState<Set<number>>(new Set())
  const [replying, setReplying] = useState<Draft | null>(null)
  const [busy, setBusy] = useState<string | null>(null)
  const signature = useCallback((id: number) => data.accounts.find(a => a.id === id)?.signature ?? '', [data.accounts])

  useEffect(() => {
    if (!thread) return
    setExpanded(new Set(thread.messages.length ? [thread.messages[thread.messages.length - 1].id] : []))
    setReplying(initialIntent && initialIntent !== 'new' && initialIntent !== 'forward' ? draftFor(initialIntent, thread, data.accounts, signature) : null)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [thread?.id])

  if (loading && !thread) {
    return (
      <div className='text-muted-foreground flex h-full items-center justify-center gap-2 text-sm'>
        <Loader2Icon className='size-4 animate-spin' /> Loading conversation…
      </div>
    )
  }
  if (!thread) {
    return (
      <div className='flex h-full flex-col items-center justify-center gap-3 p-10 text-center'>
        <div className='bg-muted grid size-14 place-items-center rounded-2xl'>
          <MailOpenIcon className='text-muted-foreground size-6' />
        </div>
        <p className='text-base font-semibold'>Select a conversation</p>
        <p className='text-muted-foreground max-w-xs text-sm'>Read the thread with its CRM company next to it, then reply, schedule a meeting or turn it into a follow-up.</p>
        <p className='text-muted-foreground hidden max-w-xs text-xs lg:block'>
          Shortcuts: <kbd className='rounded border px-1'>j</kbd> <kbd className='rounded border px-1'>k</kbd> move · <kbd className='rounded border px-1'>e</kbd> archive · <kbd className='rounded border px-1'>u</kbd> read/unread · <kbd className='rounded border px-1'>/</kbd> search
        </p>
        {data.can.edit && data.accounts.length > 0 && (
          <Button variant='outline' className='mt-2' onClick={() => onCompose('new')}>
            <PlusIcon /> New email
          </Button>
        )}
      </div>
    )
  }

  const last = thread.messages[thread.messages.length - 1]
  const earlier = thread.messages.slice(0, -1)
  const collapsedEarlier = earlier.length > 2 && !earlier.some(m => expanded.has(m.id))
  const isDraft = thread.folders.includes('draft')
  const isArchived = !thread.folders.includes('inbox') && !thread.folders.includes('sent') && !isDraft
  const toggle = (id: number) =>
    setExpanded(current => {
      const next = new Set(current)
      next.has(id) ? next.delete(id) : next.add(id)
      return next
    })

  const startReply = (intent: Intent) => {
    if (intent === 'forward' || intent === 'new') {
      onCompose(intent)
      return
    }
    setReplying(draftFor(intent, thread, data.accounts, signature))
  }

  const analyze = async () => {
    setBusy('analyze')
    try {
      const result = await api<{ message: string }>('POST', withId(data.urls.analyze, thread.id))
      notify(result.message)
      onRefresh()
    } catch (e) {
      notify((e as Error).message, true)
    } finally {
      setBusy(null)
    }
  }

  const decide = async (id: number, action: 'approve' | 'dismiss') => {
    setBusy(`s${id}`)
    try {
      const result = await api<{ message: string }>('POST', withId(data.urls.suggestion, id), { action })
      notify(result.message)
      onRefresh()
    } catch (e) {
      notify((e as Error).message, true)
    } finally {
      setBusy(null)
    }
  }

  const modify = async (action: 'read' | 'unread' | 'archive') => {
    setBusy(action)
    await onModify(thread, action)
    setBusy(null)
  }

  const pending = thread.suggestions.filter(s => s.status === 'review')

  return (
    <div className='flex h-full min-h-0 flex-col'>
      <div className='flex items-center gap-0.5 px-2 py-2 lg:px-3'>
        {onBack && (
          <Button variant='ghost' size='sm' onClick={onBack} className='mr-1 lg:hidden'>
            <ChevronLeftIcon /> Back
          </Button>
        )}
        {thread.gmail && !isArchived && !isDraft && (
          <IconAction label='Archive' onClick={() => modify('archive')} disabled={!!busy}>
            {busy === 'archive' ? <Loader2Icon className='animate-spin' /> : <ArchiveIcon />}
          </IconAction>
        )}
        {thread.gmail && (
          <IconAction label={thread.isRead ? 'Mark as unread' : 'Mark as read'} onClick={() => modify(thread.isRead ? 'unread' : 'read')} disabled={!!busy}>
            {thread.isRead ? <MailIcon /> : <MailOpenIcon />}
          </IconAction>
        )}
        {thread.context && (
          <IconAction label='Schedule a meeting' onClick={() => (window.location.href = thread.context!.scheduleUrl)}>
            <CalendarIcon />
          </IconAction>
        )}
        <div className='ml-auto flex items-center gap-0.5'>
          {data.can.edit && (
            <>
              {isDraft ? (
                <Button size='sm' variant='secondary' onClick={() => startReply('edit_draft')}>
                  <FileIcon /> Edit draft
                </Button>
              ) : (
                <>
                  <IconAction label='Reply' onClick={() => startReply('reply')}>
                    <ReplyIcon />
                  </IconAction>
                  <IconAction label='Reply all' onClick={() => startReply('reply_all')}>
                    <ReplyAllIcon />
                  </IconAction>
                  <IconAction label='Forward' onClick={() => startReply('forward')}>
                    <ForwardIcon />
                  </IconAction>
                </>
              )}
            </>
          )}
          <Separator orientation='vertical' className='mx-1 h-5 self-center' />
          <DropdownMenu>
            <DropdownMenuTrigger render={<Button variant='ghost' size='icon' aria-label='More actions' />}>
              <MoreVerticalIcon />
            </DropdownMenuTrigger>
            <DropdownMenuContent align='end' className='w-56'>
              {thread.context && (
                <DropdownMenuGroup>
                  <DropdownMenuLabel>{thread.context.name}</DropdownMenuLabel>
                  <DropdownMenuItem onClick={() => (window.location.href = thread.context!.url)}>
                    <Building2Icon /> Open company in CRM
                  </DropdownMenuItem>
                  <DropdownMenuItem onClick={() => (window.location.href = thread.context!.scheduleUrl)}>
                    <CalendarIcon /> Schedule a meeting
                  </DropdownMenuItem>
                  <DropdownMenuSeparator />
                </DropdownMenuGroup>
              )}
              {data.can.ai && (
                <DropdownMenuItem onClick={analyze} disabled={busy === 'analyze'}>
                  <SparklesIcon /> Find follow-ups with AI
                </DropdownMenuItem>
              )}
              {thread.gmail && (
                <DropdownMenuItem onClick={() => modify(thread.isRead ? 'unread' : 'read')}>
                  <MailIcon /> {thread.isRead ? 'Mark as unread' : 'Mark as read'}
                </DropdownMenuItem>
              )}
              {thread.gmail && !isArchived && !isDraft && (
                <DropdownMenuItem onClick={() => modify('archive')}>
                  <ArchiveIcon /> Archive in Gmail
                </DropdownMenuItem>
              )}
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </div>
      <Separator />

      <ScrollArea className='min-h-0 flex-1'>
        <div className='flex flex-col gap-4 p-4 lg:p-5'>
          <header className='flex flex-col gap-3'>
            <h2 className='text-xl leading-snug font-semibold tracking-tight break-words'>{thread.subject}</h2>
            <div className='flex flex-wrap items-center gap-1.5'>
              {thread.context ? (
                <a href={thread.context.url} className='bg-accent text-accent-foreground hover:bg-accent/80 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium'>
                  <Building2Icon className='size-3.5' />
                  {thread.context.name}
                </a>
              ) : (
                <Badge variant='outline' className='text-muted-foreground'>
                  Not linked to a CRM company
                </Badge>
              )}
              <Badge variant='outline' className='text-muted-foreground'>
                {thread.messages.length} {thread.messages.length === 1 ? 'message' : 'messages'}
              </Badge>
              {isDraft && <Badge variant='secondary'>Draft</Badge>}
              {isArchived && <Badge variant='secondary'>Archived</Badge>}
              <span className='text-muted-foreground ml-auto text-xs'>via {thread.account}</span>
            </div>
          </header>

          {pending.length > 0 && (
            <section className='border-border bg-accent/40 flex flex-col gap-2 rounded-xl border p-3'>
              <p className='flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase'>
                <SparklesIcon className='size-3.5' /> Suggested follow-ups
              </p>
              {pending.map(s => (
                <div key={s.id} className='bg-background flex items-start gap-3 rounded-lg border border-border p-2.5'>
                  <div className='min-w-0 flex-1'>
                    <p className='text-sm font-medium'>{s.title}</p>
                    <p className='text-muted-foreground text-xs'>
                      {s.reason}
                      {s.due && <> · due {format(new Date(s.due), 'MMM d')}</>} · {Math.round(s.confidence * 100)}% sure
                    </p>
                  </div>
                  <Button size='xs' onClick={() => decide(s.id, 'approve')} disabled={!!busy || !thread.context}>
                    <ListChecksIcon /> Create task
                  </Button>
                  <Button size='icon-xs' variant='ghost' aria-label='Dismiss' onClick={() => decide(s.id, 'dismiss')} disabled={!!busy}>
                    <XIcon />
                  </Button>
                </div>
              ))}
            </section>
          )}

          <div className='flex flex-col gap-2'>
            {collapsedEarlier ? (
              <>
                <MessageCard message={earlier[0]} expanded={expanded.has(earlier[0].id)} onToggle={() => toggle(earlier[0].id)} />
                <button
                  type='button'
                  onClick={() => setExpanded(new Set([...expanded, ...earlier.map(m => m.id)]))}
                  className='text-muted-foreground hover:text-foreground flex cursor-pointer items-center gap-2 py-1 text-xs font-medium'
                >
                  <span className='h-px flex-1 bg-border' />
                  <ChevronDownIcon className='size-3.5' /> {earlier.length - 1} earlier {earlier.length - 1 === 1 ? 'message' : 'messages'}
                  <span className='h-px flex-1 bg-border' />
                </button>
              </>
            ) : (
              earlier.map(m => <MessageCard key={m.id} message={m} expanded={expanded.has(m.id)} onToggle={() => toggle(m.id)} />)
            )}
            {last && <MessageCard message={last} expanded={expanded.has(last.id)} onToggle={() => toggle(last.id)} />}
          </div>
        </div>
      </ScrollArea>

      {data.can.edit && (
        <div className='border-t border-border p-3'>
          {replying ? (
            <Composer
              compact
              draft={replying}
              setDraft={setReplying}
              thread={thread}
              data={data}
              onCancel={() => setReplying(null)}
              onDone={(message, action) => {
                notify(message)
                setReplying(null)
                if (action === 'send') onRefresh()
              }}
            />
          ) : (
            <button
              type='button'
              onClick={() => startReply(isDraft ? 'edit_draft' : 'reply')}
              className='text-muted-foreground hover:border-ring/50 hover:text-foreground flex w-full cursor-text items-center gap-3 rounded-xl border border-border px-3 py-3 text-left text-sm'
            >
              <ReplyIcon className='size-4' />
              {isDraft ? 'Continue this draft…' : `Reply to ${last?.isFromMe ? thread.reply.to || 'this thread' : last?.from ?? 'this thread'}…`}
            </button>
          )}
        </div>
      )}
    </div>
  )
}

/* ---------- List ---------- */

function MailItem({ thread, selected, onClick }: { thread: ThreadSummary; selected: boolean; onClick: () => void }) {
  return (
    <button
      type='button'
      onClick={onClick}
      aria-current={selected ? 'true' : undefined}
      className={cn(
        'group relative flex w-full cursor-pointer items-start gap-3 rounded-xl border border-transparent px-3 py-2.5 text-left transition-colors',
        selected ? 'bg-accent border-border' : 'hover:bg-muted/60'
      )}
    >
      {!thread.isRead && <span className='bg-primary absolute top-1/2 left-1 size-1.5 -translate-y-1/2 rounded-full' aria-label='Unread' />}
      <PersonAvatar name={thread.from} email={thread.fromEmail} className='mt-0.5 size-9' />
      <div className='flex min-w-0 flex-1 flex-col gap-0.5'>
        <div className='flex items-center gap-2'>
          <span className={cn('min-w-0 flex-1 truncate text-sm', thread.isRead ? 'text-foreground/80' : 'text-foreground font-semibold')}>{thread.from}</span>
          {thread.hasAttachments && <PaperclipIcon className='text-muted-foreground size-3.5 shrink-0' />}
          <span className={cn('shrink-0 text-[11px] tabular-nums', thread.isRead ? 'text-muted-foreground' : 'text-foreground font-semibold')}>{listDate(thread.date)}</span>
        </div>
        <p className={cn('truncate text-[13px]', thread.isRead ? 'text-foreground/75' : 'text-foreground font-semibold')}>{thread.subject}</p>
        <p className='text-muted-foreground line-clamp-1 text-xs'>{thread.preview || 'No preview'}</p>
        {(thread.company || thread.needsReview || thread.folders.includes('draft')) && (
          <div className='mt-1 flex flex-wrap gap-1'>
            {thread.folders.includes('draft') && <Badge variant='secondary'>Draft</Badge>}
            {thread.company && (
              <Badge variant='outline' className='max-w-40'>
                <Building2Icon />
                <span className='truncate'>{thread.company}</span>
              </Badge>
            )}
            {thread.needsReview && (
              <Badge variant='outline' className='border-amber-300 text-amber-700'>
                Check contact match
              </Badge>
            )}
          </div>
        )}
      </div>
    </button>
  )
}

/* ---------- Mailbox navigation ---------- */

function MailNav({
  data,
  view,
  account,
  onView,
  onAccount,
  onCompose,
  onSync,
  syncing,
  jarvisCount = 0
}: {
  jarvisCount?: number
  data: InboxData
  view: MailView
  account: number | null
  onView: (view: MailView) => void
  onAccount: (id: number | null) => void
  onCompose: () => void
  onSync: (account: MailAccount) => void
  syncing: number | null
}) {
  const links = [
    { label: 'Calls & follow-ups', href: data.urls.calls, icon: PhoneIcon },
    { label: 'AI conversations', href: data.urls.ai, icon: BotIcon },
    { label: 'Meetings', href: data.urls.calendar, icon: CalendarIcon },
    { label: 'Tasks', href: data.urls.tasks, icon: ListChecksIcon },
    { label: 'Customer support', href: data.urls.support, icon: HeadphonesIcon }
  ]
  const item = (active: boolean) =>
    cn('h-9 w-full justify-start gap-2.5 px-2.5 font-normal', active ? 'bg-primary text-primary-foreground hover:bg-primary hover:text-primary-foreground' : 'text-foreground/80 hover:bg-muted')

  return (
    <div className='flex min-h-0 flex-1 flex-col'>
      {data.can.edit && data.accounts.length > 0 && (
        <div className='p-3'>
          <Button className='h-10 w-full rounded-xl' onClick={onCompose}>
            <PlusIcon /> Compose
          </Button>
        </div>
      )}
      <ScrollArea className='min-h-0 flex-1'>
        <div className='flex flex-col gap-5 p-3 pt-1'>
          <nav className='grid grid-cols-1 gap-0.5' aria-label='Mailboxes'>
            <p className='text-muted-foreground px-2.5 pb-1.5 text-[11px] font-semibold tracking-wider uppercase'>Mailboxes</p>
            {VIEWS.map(v => (
              <Button key={v.id} variant='ghost' className={item(view === v.id)} onClick={() => onView(v.id)} title={v.hint}>
                <v.icon className='size-4 opacity-80' />
                {v.label}
                {v.id === 'unread' && data.unread > 0 && <span className='ml-auto text-xs tabular-nums opacity-80'>{data.unread > 999 ? '999+' : data.unread}</span>}
                {v.id === 'jarvis' && jarvisCount > 0 && <span className='bg-primary text-primary-foreground ml-auto rounded-full px-1.5 text-[11px] font-semibold tabular-nums'>{jarvisCount}</span>}
              </Button>
            ))}
          </nav>

          <Separator />

          <div className='grid grid-cols-1 gap-0.5'>
            <p className='text-muted-foreground px-2.5 pb-1.5 text-[11px] font-semibold tracking-wider uppercase'>Email accounts</p>
            {data.accounts.length > 1 && (
              <Button variant='ghost' className={item(account === null)} onClick={() => onAccount(null)}>
                <InboxIcon className='size-4 opacity-80' /> All accounts
              </Button>
            )}
            {data.accounts.map(a => (
              <div key={a.id} className='flex flex-col'>
                <Button variant='ghost' className={item(account === a.id)} onClick={() => onAccount(account === a.id ? null : a.id)} title={a.address}>
                  <span className={cn('size-2 shrink-0 rounded-full', a.status === 'error' ? 'bg-red-500' : a.status === 'queued' || a.status === 'syncing' || a.importing ? 'bg-amber-400' : 'bg-emerald-500')} />
                  <span className='truncate'>{a.address}</span>
                </Button>
                {(a.error || a.importing) && (
                  <div className='text-muted-foreground flex items-center gap-1.5 px-2.5 pb-1 text-[11px]'>
                    {a.error ? <AlertCircleIcon className='size-3 shrink-0 text-red-500' /> : <Loader2Icon className='size-3 shrink-0 animate-spin' />}
                    <span className='min-w-0 flex-1 truncate'>{a.error ? 'Sync stopped' : 'Importing older mail'}</span>
                    {a.error && (
                      <button type='button' className='text-foreground cursor-pointer font-medium underline' onClick={() => onSync(a)} disabled={syncing === a.id}>
                        {syncing === a.id ? 'Retrying…' : 'Retry'}
                      </button>
                    )}
                  </div>
                )}
              </div>
            ))}
            <Button variant='ghost' className={item(false)} render={<a href={data.urls.connectGoogle} target='_top' />}>
              <PlusIcon className='size-4 opacity-80' /> {data.accounts.length ? 'Add Gmail account' : 'Connect Gmail'}
            </Button>
          </div>

          <Separator />

          <nav className='grid grid-cols-1 gap-0.5' aria-label='More from the CRM'>
            <p className='text-muted-foreground px-2.5 pb-1.5 text-[11px] font-semibold tracking-wider uppercase'>Workspace</p>
            {links.map(l => (
              <Button key={l.label} variant='ghost' className={item(false)} render={<a href={l.href} />}>
                <l.icon className='size-4 opacity-80' /> {l.label}
              </Button>
            ))}
          </nav>
        </div>
      </ScrollArea>
    </div>
  )
}

/* ---------- App ---------- */

export default function BlackSyncInbox({ initial }: { initial: InboxData }) {
  const [data] = useState(initial)
  const [threads, setThreads] = useState(initial.threads)
  const [jarvisDrafts, setJarvisDrafts] = useState<JarvisDraft[]>(initial.jarvisDrafts ?? [])
  const [page, setPage] = useState(initial.page)
  const [hasMore, setHasMore] = useState(initial.hasMore)
  const [view, setView] = useState<MailView>(initial.view)
  const [account, setAccount] = useState<number | null>(initial.filters.account ? Number(initial.filters.account) : null)
  const [query, setQuery] = useState(String(initial.filters.q ?? ''))
  const [filters, setFilters] = useState({ industry: String(initial.filters.industry ?? ''), pipeline: String(initial.filters.pipeline ?? ''), source: String(initial.filters.source ?? '') })
  type ListTab = 'all' | 'focused' | 'unread'
  const [tab, setTabState] = useState<ListTab>(() => {
    const saved = typeof window !== 'undefined' ? window.localStorage.getItem('ws-inbox-tab') : null
    return saved === 'focused' ? 'focused' : 'all'
  })
  const setTab = useCallback((next: ListTab) => {
    setTabState(next)
    // Focused is a reading preference, so it stays on; Unread is a quick filter that doesn't.
    if (next !== 'unread') window.localStorage.setItem('ws-inbox-tab', next)
  }, [])
  const [order, setOrder] = useState<'newest' | 'oldest'>('newest')
  const [listLoading, setListLoading] = useState(false)
  const [selectedId, setSelectedId] = useState<number | null>(initial.selected?.id ?? null)
  const [thread, setThread] = useState<Thread | null>(initial.selected)
  const [threadLoading, setThreadLoading] = useState(false)
  const [mobileView, setMobileView] = useState<'list' | 'detail'>(initial.selected ? 'detail' : 'list')
  const [navOpen, setNavOpen] = useState(false)
  const [composer, setComposer] = useState<Draft | null>(null)
  const [toast, setToast] = useState<{ message: string; error?: boolean } | null>(null)
  const [syncing, setSyncing] = useState<number | null>(null)
  const firstLoad = useRef(true)
  const listRequest = useRef(0)
  const organization = initial.filters.organization ? String(initial.filters.organization) : ''
  const signature = useCallback((id: number) => data.accounts.find(a => a.id === id)?.signature ?? '', [data.accounts])

  const notify = useCallback((message: string, error?: boolean) => {
    setToast({ message, error })
    window.setTimeout(() => setToast(current => (current?.message === message ? null : current)), 4500)
  }, [])

  const reviewDraft = useCallback(
    (d: JarvisDraft) => {
      const accountId = data.accounts.find(a => a.provider === 'google')?.id ?? data.accounts[0]?.id ?? 0
      const sig = signature(accountId)
      setComposer({ intent: 'new', accountId, to: d.to, cc: '', subject: d.subject, body: d.body + (sig && !d.body.includes(sig) ? `\n\n${sig}` : ''), showCc: false, jarvis: d })
    },
    [data.accounts, signature]
  )

  useEffect(() => {
    const open = initial.openDraft ? (initial.jarvisDrafts ?? []).find(d => d.id === Number(initial.openDraft)) : null
    if (open) reviewDraft(open)
  }, [initial, reviewDraft])

  /** Closing the review keeps any edits on the draft; nothing is sent. */
  const closeComposer = useCallback(() => {
    const d = composer
    setComposer(null)
    const j = d?.jarvis
    if (!d || !j || (d.subject === j.subject && d.body.trim() === j.body.trim() && d.to === j.to) || !d.subject.trim() || !d.body.trim()) return
    setJarvisDrafts(list => list.map(x => (x.id === j.id ? { ...x, to: d.to, subject: d.subject, body: d.body } : x)))
    api('PUT', withId(data.urls.jarvisDraft, j.id), { to: d.to, subject: d.subject, body: d.body }).catch(() => undefined)
  }, [composer, data.urls.jarvisDraft])

  const dismissDraft = useCallback(
    async (d: JarvisDraft) => {
      try {
        const r = await api<{ message: string }>('POST', withId(data.urls.jarvisDismiss, d.id))
        setJarvisDrafts(list => list.filter(x => x.id !== d.id))
        setComposer(c => (c?.jarvis?.id === d.id ? null : c))
        notify(r.message)
      } catch (e) {
        notify((e as Error).message, true)
      }
    },
    [data.urls.jarvisDismiss, notify]
  )

  useEffect(() => {
    if (initial.compose === 'new' || initial.compose === 'forward') setComposer(draftFor(initial.compose, initial.selected, initial.accounts, signature))
  }, [initial, signature])

  const params = useCallback(
    (extra: Record<string, string | number | null | undefined> = {}) => {
      const p = new URLSearchParams()
      const values: Record<string, string | number | null | undefined> = { view: view === 'all' ? null : view, account, q: query.trim() || null, organization: organization || null, ...filters, ...extra }
      Object.entries(values).forEach(([k, v]) => v !== null && v !== undefined && v !== '' && p.set(k, String(v)))
      return p
    },
    [view, account, query, filters, organization]
  )

  // Keep the address bar in step so refresh and bookmarks reopen the same place.
  useEffect(() => {
    const p = params({ message: selectedId })
    const qs = p.toString()
    window.history.replaceState(null, '', `${window.location.pathname}${qs ? `?${qs}` : ''}`)
  }, [params, selectedId])

  const loadList = useCallback(
    async (nextPage = 1) => {
      const id = ++listRequest.current
      setListLoading(true)
      try {
        const result = await api<{ threads: ThreadSummary[]; page: number; hasMore: boolean; jarvisDrafts?: JarvisDraft[] }>('GET', `${data.urls.inbox}?${params({ page: nextPage }).toString()}`)
        if (id !== listRequest.current) return
        if (result.jarvisDrafts) setJarvisDrafts(result.jarvisDrafts)
        setThreads(current => (nextPage === 1 ? result.threads : [...current, ...result.threads.filter(t => !current.some(c => c.id === t.id))]))
        setPage(result.page)
        setHasMore(result.hasMore)
      } catch (e) {
        if (id === listRequest.current) notify((e as Error).message, true)
      } finally {
        if (id === listRequest.current) setListLoading(false)
      }
    },
    [data.urls.inbox, params, notify]
  )

  useEffect(() => {
    if (firstLoad.current) {
      firstLoad.current = false
      return
    }
    const timer = window.setTimeout(() => loadList(1), query ? 300 : 0)
    return () => window.clearTimeout(timer)
  }, [view, account, query, filters, loadList])

  const openThread = useCallback(
    async (id: number, silent = false) => {
      setSelectedId(id)
      setMobileView('detail')
      if (!silent) {
        setThreadLoading(true)
        setThread(current => (current?.id === id ? current : null))
      }
      try {
        const result = await api<Thread>('GET', `${withId(data.urls.thread, id)}${organization ? `?organization=${organization}` : ''}`)
        setThread(result)
        const summary = threads.find(t => t.id === id)
        if (!silent && result.gmail && summary && !summary.isRead && data.can.edit) {
          // Opening a conversation marks it read, as in Gmail.
          setThreads(current => current.map(t => (t.id === id ? { ...t, isRead: true } : t)))
          setThread({ ...result, isRead: true })
          api('POST', withId(data.urls.modify, id), { action: 'read' }).catch(() => undefined)
        }
      } catch (e) {
        notify((e as Error).message, true)
      } finally {
        setThreadLoading(false)
      }
    },
    [data.urls.thread, data.urls.modify, data.can.edit, organization, threads, notify]
  )

  useEffect(() => {
    if (!selectedId || !thread?.formattingPending) return
    let attempts = 0
    const timer = window.setInterval(() => {
      if (++attempts > 10) { window.clearInterval(timer); return }
      void openThread(selectedId, true)
    }, 3000)
    return () => window.clearInterval(timer)
  }, [selectedId, thread?.formattingPending, openThread])

  const modify = useCallback(
    async (target: Thread, action: 'read' | 'unread' | 'archive') => {
      try {
        await api('POST', withId(data.urls.modify, target.id), { action })
        if (action === 'archive') {
          setThreads(current => current.filter(t => t.id !== target.id))
          setThread(null)
          setSelectedId(null)
          setMobileView('list')
          notify('Archived in Gmail.')
        } else {
          setThreads(current => current.map(t => (t.id === target.id ? { ...t, isRead: action === 'read' } : t)))
          setThread({ ...target, isRead: action === 'read' })
          notify(action === 'read' ? 'Marked as read.' : 'Marked as unread.')
        }
      } catch (e) {
        notify((e as Error).message, true)
      }
    },
    [data.urls.modify, notify]
  )

  const sync = async (target: MailAccount) => {
    setSyncing(target.id)
    try {
      await fetch(target.syncUrl, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } })
      notify('Sync restarted. New mail will appear in a minute.')
    } catch {
      notify('Could not restart the sync. Try reconnecting Gmail.', true)
    } finally {
      setSyncing(null)
    }
  }

  const visible = useMemo(() => {
    // Focused hides newsletters, receipts and automatic alerts, so real conversations stand out.
    const list = tab === 'unread' ? threads.filter(t => !t.isRead) : tab === 'focused' ? threads.filter(t => !t.promotional && !t.automated) : threads
    return order === 'oldest' ? [...list].reverse() : list
  }, [threads, tab, order])

  // Keyboard: j / k move through the list, e archives, u toggles read, / searches, Esc goes back to the list.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.metaKey || e.ctrlKey || e.altKey || composer) return
      const target = e.target as HTMLElement | null
      if (target && (target.closest('input, textarea, select, [contenteditable="true"]') || target.isContentEditable)) return
      const index = visible.findIndex(t => t.id === selectedId)
      if (e.key === 'j' || e.key === 'k') {
        const next = visible[e.key === 'j' ? Math.min(visible.length - 1, index + 1) : Math.max(0, index < 0 ? 0 : index - 1)]
        if (next && next.id !== selectedId) {
          e.preventDefault()
          openThread(next.id)
          document.querySelector(`[data-mail-id="${next.id}"]`)?.scrollIntoView({ block: 'nearest' })
        }
      } else if (e.key === 'e' && thread && data.can.edit && thread.gmail) {
        e.preventDefault()
        const after = visible[index + 1] ?? visible[index - 1]
        modify(thread, 'archive').then(() => after && openThread(after.id))
      } else if (e.key === 'u' && thread && data.can.edit && thread.gmail) {
        e.preventDefault()
        modify(thread, thread.isRead ? 'unread' : 'read')
      } else if (e.key === '/') {
        e.preventDefault()
        document.querySelector<HTMLInputElement>('input[aria-label="Search mail"]')?.focus()
      } else if (e.key === 'Escape' && selectedId) {
        setMobileView('list')
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [visible, selectedId, thread, composer, data.can.edit, openThread, modify])

  const viewLabel = VIEWS.find(v => v.id === view)?.label ?? 'Inbox'
  const activeFilters = Object.values(filters).filter(Boolean).length
  const brokenAccount = data.accounts.find(a => a.error)

  const changeView = (next: MailView) => {
    setView(next)
    if (tab === 'unread') setTab('all')
    setNavOpen(false)
    setMobileView('list')
  }

  const listPanel = (
    <Tabs value={tab} onValueChange={value => setTab(value as ListTab)} className='flex h-full min-h-0 flex-col gap-0'>
      <div className='flex items-center gap-2 px-3 pt-3 pb-2'>
        <Button variant='ghost' size='icon' className='lg:hidden' onClick={() => setNavOpen(true)} aria-label='Mailboxes'>
          <MenuIcon />
        </Button>
        <div className='min-w-0 flex-1'>
          <h1 className='truncate text-lg font-bold tracking-tight'>{data.organization ? data.organization.name : viewLabel}</h1>
          {data.organization && <p className='text-muted-foreground truncate text-xs'>Email with this company · {viewLabel}</p>}
        </div>
        <TabsList className='h-8'>
          <TabsTrigger value='all' className='text-xs font-normal'>
            All
          </TabsTrigger>
          <TabsTrigger value='focused' className='text-xs font-normal' title='Hide newsletters, receipts and automatic alerts'>
            Focused
          </TabsTrigger>
          <TabsTrigger value='unread' className='text-xs font-normal'>
            Unread
          </TabsTrigger>
        </TabsList>
      </div>
      <div className='flex items-center gap-2 px-3 pb-3'>
        <InputGroup className='h-9 flex-1 rounded-xl bg-background'>
          <InputGroupAddon>
            <SearchIcon className='size-4' />
          </InputGroupAddon>
          <InputGroupInput type='search' placeholder='Search people, subjects, text' value={query} onChange={e => setQuery(e.target.value)} aria-label='Search mail' />
          {listLoading && <Loader2Icon className='text-muted-foreground mr-2 size-4 shrink-0 animate-spin' />}
        </InputGroup>
        <Popover>
          <PopoverTrigger render={<Button variant='outline' size='icon' className='relative size-9 shrink-0 rounded-xl' aria-label='Filters' />}>
            <SlidersHorizontalIcon />
            {activeFilters > 0 && <span className='bg-primary text-primary-foreground absolute -top-1 -right-1 grid size-4 place-items-center rounded-full text-[10px]'>{activeFilters}</span>}
          </PopoverTrigger>
          <PopoverContent align='end' className='w-64'>
            <p className='text-sm font-semibold'>Filter by CRM data</p>
            {(
              [
                ['industry', 'Industry', data.options.industries.map(o => [String(o.id), o.name])],
                ['pipeline', 'Pipeline', data.options.pipelines.map(o => [String(o.id), o.name])],
                ['source', 'Lead source', data.options.sources.map(o => [String(o.id), o.label])]
              ] as [keyof typeof filters, string, string[][]][]
            ).map(([key, label, options]) => (
              <label key={key} className='flex flex-col gap-1 text-xs font-medium'>
                {label}
                <select
                  className='h-8 rounded-lg border border-input bg-background px-2 text-sm font-normal text-foreground'
                  value={filters[key]}
                  onChange={e => setFilters({ ...filters, [key]: e.target.value })}
                >
                  <option value=''>Any</option>
                  {options.map(([value, text]) => (
                    <option key={value} value={value}>
                      {text}
                    </option>
                  ))}
                </select>
              </label>
            ))}
            {activeFilters > 0 && (
              <Button variant='ghost' size='sm' onClick={() => setFilters({ industry: '', pipeline: '', source: '' })}>
                Clear filters
              </Button>
            )}
          </PopoverContent>
        </Popover>
        <DropdownMenu>
          <DropdownMenuTrigger render={<Button variant='outline' size='icon' className='size-9 shrink-0 rounded-xl' aria-label='Sort' />}>
            <ArrowDownUpIcon />
          </DropdownMenuTrigger>
          <DropdownMenuContent align='end'>
            <DropdownMenuRadioGroup value={order} onValueChange={value => setOrder(value as 'newest' | 'oldest')}>
              <DropdownMenuRadioItem value='newest'>Newest first</DropdownMenuRadioItem>
              <DropdownMenuRadioItem value='oldest'>Oldest first</DropdownMenuRadioItem>
            </DropdownMenuRadioGroup>
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
      {brokenAccount && (
        <div className='mx-3 mb-2 flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200'>
          <AlertCircleIcon className='size-4 shrink-0' />
          <span className='min-w-0 flex-1'>
            <b>{brokenAccount.address}</b> stopped syncing.
          </span>
          <Button size='xs' variant='outline' className='bg-background' onClick={() => sync(brokenAccount)} disabled={syncing === brokenAccount.id}>
            <RefreshCwIcon className={cn(syncing === brokenAccount.id && 'animate-spin')} /> Retry
          </Button>
          <a href={data.urls.connectGoogle} target='_top' className='font-medium underline'>
            Reconnect
          </a>
        </div>
      )}
      <Separator />
      <ScrollArea className='min-h-0 flex-1'>
        <div className='flex flex-col gap-0.5 p-2'>
          {view === 'jarvis' ? (
            jarvisDrafts.length === 0 ? (
              <div className='flex flex-col items-center gap-2 px-6 py-16 text-center'>
                <div className='bg-muted grid size-12 place-items-center rounded-2xl'>
                  <SparklesIcon className='text-muted-foreground size-5' />
                </div>
                <p className='text-sm font-semibold'>No drafts waiting</p>
                <p className='text-muted-foreground text-xs'>Ask Jarvis to write a follow-up and it lands here for your OK. Nothing sends until you approve it.</p>
              </div>
            ) : (
              jarvisDrafts.map(d => (
                <div key={d.id} className={cn('group flex items-start gap-3 rounded-xl px-3 py-2.5 transition-colors hover:bg-muted/70', composer?.jarvis?.id === d.id && 'bg-muted')}>
                  <button type='button' className='flex min-w-0 flex-1 cursor-pointer items-start gap-3 text-left' onClick={() => reviewDraft(d)}>
                    <PersonAvatar name={d.toName || d.lead || d.to} email={d.to} className='size-9' />
                    <span className='min-w-0 flex-1'>
                      <span className='flex items-baseline justify-between gap-2'>
                        <span className='truncate text-sm font-semibold'>{d.toName || d.to || 'No email on file'}</span>
                        <span className='text-muted-foreground shrink-0 text-xs'>{listDate(d.date)}</span>
                      </span>
                      <span className='text-muted-foreground block truncate text-xs'>{d.lead}</span>
                      <span className='block truncate text-sm'>{d.subject}</span>
                      <span className='text-muted-foreground line-clamp-2 text-xs'>{d.body.replace(/\s+/g, ' ')}</span>
                    </span>
                  </button>
                  <div className='flex shrink-0 flex-col gap-1'>
                    <Button size='xs' onClick={() => reviewDraft(d)}>Review</Button>
                    <Button size='xs' variant='ghost' onClick={() => dismissDraft(d)}>Discard</Button>
                  </div>
                </div>
              ))
            )
          ) : visible.length === 0 && !listLoading ? (
            <div className='flex flex-col items-center gap-2 px-6 py-16 text-center'>
              <div className='bg-muted grid size-12 place-items-center rounded-2xl'>
                <InboxIcon className='text-muted-foreground size-5' />
              </div>
              {data.accounts.length === 0 ? (
                <>
                  <p className='text-sm font-semibold'>Connect your email</p>
                  <p className='text-muted-foreground text-xs'>Your Gmail conversations show up here next to the CRM companies they belong to. Only you can see your mailbox.</p>
                  <Button className='mt-2' render={<a href={data.urls.connectGoogle} target='_top' />}>
                    <MailIcon /> Connect Gmail
                  </Button>
                </>
              ) : (
                <>
                  <p className='text-sm font-semibold'>{query || activeFilters ? 'No matches' : data.accounts.some(a => a.importing) ? 'Gmail connected — importing your history' : tab === 'unread' ? "You're all caught up" : tab === 'focused' && threads.length > 0 ? 'Only automatic mail here' : 'Nothing here yet'}</p>
                  <p className='text-muted-foreground text-xs'>{query || activeFilters ? 'Try a different search or clear the filters.' : data.accounts.some(a => a.importing) ? 'Your account is connected. Messages are importing; you do not need to connect again.' : 'New conversations appear here as Gmail syncs.'}</p>
                </>
              )}
            </div>
          ) : (
            visible.map(t => (
              <div key={t.id} data-mail-id={t.id}>
                <MailItem thread={t} selected={selectedId === t.id} onClick={() => openThread(t.id)} />
              </div>
            ))
          )}
          {hasMore && (
            <Button variant='ghost' size='sm' className='mx-auto my-2' disabled={listLoading} onClick={() => loadList(page + 1)}>
              {listLoading ? <Loader2Icon className='animate-spin' /> : <ChevronDownIcon />} Load older conversations
            </Button>
          )}
        </div>
      </ScrollArea>
    </Tabs>
  )

  const reader = (
    <Reader
      thread={thread}
      loading={threadLoading}
      data={data}
      onModify={modify}
      onCompose={intent => setComposer(draftFor(intent, intent === 'new' ? null : thread, data.accounts, signature))}
      onBack={() => setMobileView('list')}
      onRefresh={() => selectedId && openThread(selectedId, true)}
      notify={notify}
      initialIntent={initial.selected?.id === thread?.id ? initial.compose : null}
    />
  )

  const nav = (
    <MailNav
      data={data}
      view={view}
      account={account}
      onView={changeView}
      onAccount={id => {
        setAccount(id)
        setNavOpen(false)
      }}
      onCompose={() => {
        setNavOpen(false)
        setComposer(draftFor('new', null, data.accounts, signature))
      }}
      onSync={sync}
      syncing={syncing}
      jarvisCount={jarvisDrafts.length}
    />
  )

  return (
    <TooltipProvider>
      <div className='bs-mail text-foreground relative flex h-full min-h-0 flex-col'>
        <div className='hidden h-full min-h-0 lg:flex'>
          <ResizablePanelGroup orientation='horizontal' className='bg-background h-full items-stretch overflow-hidden rounded-2xl border border-border shadow-sm'>
            <ResizablePanel defaultSize='17%' minSize='13%' maxSize='26%' className='bg-card flex min-h-0 flex-col'>
              {nav}
            </ResizablePanel>
            <ResizableHandle />
            <ResizablePanel defaultSize='31%' minSize='22%' className='flex min-h-0 flex-col'>
              {listPanel}
            </ResizablePanel>
            <ResizableHandle withHandle />
            <ResizablePanel defaultSize='52%' minSize='32%' className='flex min-h-0 flex-col'>
              {reader}
            </ResizablePanel>
          </ResizablePanelGroup>
        </div>

        <div className='bg-background flex h-full min-h-0 flex-col overflow-hidden rounded-2xl border border-border lg:hidden'>{mobileView === 'list' ? listPanel : reader}</div>

        <Sheet open={navOpen} onOpenChange={setNavOpen}>
          <SheetContent side='left' showCloseButton={false} className='gap-0 p-0'>
            <SheetTitle className='sr-only'>Mailboxes</SheetTitle>
            <SheetDescription className='sr-only'>Choose a mailbox, account or another CRM inbox.</SheetDescription>
            {nav}
          </SheetContent>
        </Sheet>

        <Sheet open={!!composer} onOpenChange={open => !open && closeComposer()}>
          <SheetContent side='right' className='gap-0 p-0'>
            <div className='flex items-center gap-2 border-b border-border px-4 py-3 pr-12'>
              <SheetTitle>{composer?.jarvis ? 'Review Jarvis\'s draft' : composer?.intent === 'forward' ? 'Forward' : 'New email'}</SheetTitle>
              <SheetDescription className='sr-only'>Write an email from your connected Gmail account.</SheetDescription>
            </div>
            <div className='flex min-h-0 flex-1 flex-col p-4'>
              {composer?.jarvis && (
                <div className='mb-3 flex items-start gap-2 rounded-xl border border-border bg-muted/50 px-3 py-2 text-xs'>
                  <SparklesIcon className='mt-0.5 size-3.5 shrink-0' />
                  <span className='min-w-0 flex-1'>
                    Jarvis wrote this{composer.jarvis.lead ? <> for {composer.jarvis.leadUrl ? <a className='font-medium underline' href={composer.jarvis.leadUrl}>{composer.jarvis.lead}</a> : composer.jarvis.lead}</> : null}
                    {composer.jarvis.why ? <> · “{composer.jarvis.why}”</> : null}. Edit anything; it only sends when you press Send and confirm.
                  </span>
                  <button type='button' className='text-muted-foreground hover:text-foreground shrink-0 underline' onClick={() => composer.jarvis && dismissDraft(composer.jarvis)}>Discard</button>
                </div>
              )}
              {composer && (
                <Composer
                  draft={composer}
                  setDraft={setComposer}
                  thread={composer.intent === 'forward' ? thread : null}
                  data={data}
                  onCancel={closeComposer}
                  onDone={(message, action) => {
                    notify(message)
                    const sentId = composer.jarvis?.id
                    if (sentId) setJarvisDrafts(list => list.filter(x => x.id !== sentId))
                    setComposer(null)
                    if (action === 'send') loadList(1)
                  }}
                />
              )}
            </div>
          </SheetContent>
        </Sheet>

        {toast && (
          <div
            role='status'
            className={cn(
              'bs-mail-popup fixed bottom-6 left-1/2 z-[99] flex max-w-[90vw] -translate-x-1/2 items-center gap-2 rounded-xl px-4 py-2.5 text-sm shadow-lg',
              toast.error ? 'bg-red-600 text-white' : 'bg-foreground text-background'
            )}
          >
            {toast.error ? <AlertCircleIcon className='size-4' /> : <CheckIcon className='size-4' />}
            {toast.message}
          </div>
        )}
      </div>
    </TooltipProvider>
  )
}
