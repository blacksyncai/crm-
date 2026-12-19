import { createRoot } from 'react-dom/client';
import BlackSyncInbox, { type InboxData } from '@/components/ui/blacksync-inbox';

const root = document.getElementById('blacksync-inbox');
const state = document.getElementById('blacksync-inbox-data');
if (root && state) {
    const data = JSON.parse(state.textContent || '{}') as InboxData;
    createRoot(root).render(<BlackSyncInbox initial={data} />);
}
