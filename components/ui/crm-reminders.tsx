import * as React from 'react';
import { RemindersTaskCard, type ReminderTaskItem } from '@/components/ui/reminders-task-card';

/** The reminders card, kept in step with the CRM's own tasks (the Tasks board). */
interface BoardCard { id: number; title: string; status: string }

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const OPEN = ['todo', 'in_progress', 'review'];
const LIMIT = 8;

async function call(url: string, method: string, body?: unknown) {
  const response = await fetch(url, {
    method, credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  if (!response.ok) throw new Error(String(response.status));
  return response.json().catch(() => ({}));
}

const clock = () => new Date().toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });

export function CrmReminders({ tasksUrl }: { tasksUrl: string }) {
  const [tasks, setTasks] = React.useState<ReminderTaskItem[] | null>(null);
  const [more, setMore] = React.useState(0);
  const [problem, setProblem] = React.useState('');
  const [time, setTime] = React.useState(clock);
  const statuses = React.useRef(new Map<string, string>());
  const pendingDeletes = React.useRef(new Map<string, ReturnType<typeof setTimeout>>());
  const created = React.useRef(new Map<string, Promise<string>>());
  const reorderTimer = React.useRef<ReturnType<typeof setTimeout> | null>(null);

  const load = React.useCallback(async () => {
    try {
      const board = await call(tasksUrl + '/board?assignee=me', 'GET');
      const open: BoardCard[] = OPEN.flatMap((status) => board.columns?.[status] ?? []);
      open.forEach((card) => statuses.current.set(String(card.id), card.status));
      setMore(Math.max(0, open.length - LIMIT));
      setTasks(open.slice(0, LIMIT).map((card) => ({
        id: String(card.id),
        label: card.title,
        completed: false,
      })));
      setProblem('');
    } catch {
      setProblem('Your tasks could not be loaded.');
      setTasks([]);
    }
  }, [tasksUrl]);

  React.useEffect(() => { void load(); }, [load]);
  React.useEffect(() => { const timer = setInterval(() => setTime(clock()), 30000); return () => clearInterval(timer); }, []);

  // A task added a moment ago gets its CRM id once the save returns.
  const realId = (id: string) => created.current.get(id) ?? Promise.resolve(id);
  const failed = () => { setProblem('That change was not saved. Showing your tasks as they are now.'); void load(); };

  const onTasksChange = (next: ReminderTaskItem[]) => {
    // Undo puts a deleted task back: stop its pending delete.
    next.forEach((task) => {
      const timer = pendingDeletes.current.get(task.id);
      if (timer) { clearTimeout(timer); pendingDeletes.current.delete(task.id); }
    });
    const before = tasks ?? [];
    setTasks(next);
    const reordered = next.length === before.length && next.some((task, i) => task.id !== before[i]?.id) && next.every((task) => before.some((b) => b.id === task.id));
    if (reordered) {
      if (reorderTimer.current) clearTimeout(reorderTimer.current);
      reorderTimer.current = setTimeout(async () => {
        const ids = await Promise.all(next.filter((t) => !t.completed).map((t) => realId(t.id)));
        if (!ids.length) return;
        call(`${tasksUrl}/${ids[0]}/move`, 'PUT', { status: statuses.current.get(ids[0]) ?? 'todo', order: ids.map(Number) }).catch(failed);
      }, 700);
    }
    // A rename (double-click) saves the new title.
    next.forEach((task) => {
      const old = before.find((b) => b.id === task.id);
      if (old && old.label !== task.label) {
        realId(task.id).then((id) => call(`${tasksUrl}/${id}`, 'PUT', { title: task.label })).catch(failed);
      }
    });
  };

  const onToggleTask = (task: ReminderTaskItem) => {
    realId(task.id).then((id) => {
      const status = task.completed ? 'done' : (statuses.current.get(id) && statuses.current.get(id) !== 'done' ? statuses.current.get(id)! : 'todo');
      return call(`${tasksUrl}/${id}/move`, 'PUT', { status });
    }).catch(failed);
  };

  const onAddTask = (task: ReminderTaskItem) => {
    const saving = call(tasksUrl, 'POST', { title: task.label }).then((data) => {
      const id = String(data.id);
      statuses.current.set(id, 'todo');
      return id;
    });
    created.current.set(task.id, saving);
    saving.catch(failed);
  };

  // Deleting waits until the undo button is gone, so Undo needs nothing from the server.
  const onDeleteTask = (task: ReminderTaskItem) => {
    pendingDeletes.current.set(task.id, setTimeout(() => {
      pendingDeletes.current.delete(task.id);
      realId(task.id).then((id) => call(`${tasksUrl}/${id}`, 'DELETE')).catch(failed);
    }, 3800));
  };

  if (tasks === null) {
    return <div className="cb-faint grid min-h-[340px] w-full max-w-[420px] place-items-center rounded-[56px] border border-dashed border-[var(--cb-line)] text-sm">Loading your tasks…</div>;
  }

  return (
    <div className="flex w-full flex-col items-center gap-2.5">
      <RemindersTaskCard
        className="mx-auto"
        headerTitle="Reminders"
        time={time}
        heading={tasks.length ? 'Your tasks' : 'Nothing due'}
        tasks={tasks}
        onTasksChange={onTasksChange}
        onToggleTask={onToggleTask}
        onAddTask={onAddTask}
        onDeleteTask={onDeleteTask}
        addPlaceholder="Add a task…"
        emptyText="You're clear. Add a task with +."
      />
      {problem ? <p role="alert" className="text-center text-xs text-[#b4442e]">{problem}</p> : null}
      <a className="cb-faint text-center text-xs underline-offset-2 hover:underline" href={tasksUrl}>
        {more ? `${more} more on the Tasks board` : 'Open the Tasks board'} · double-click a task to rename it
      </a>
    </div>
  );
}

export default CrmReminders;
