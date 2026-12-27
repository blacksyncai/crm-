import React from 'react';
import { createRoot } from 'react-dom/client';
import CorbelDashboard from '@/components/ui/corbel-sales-dashboard';
import type { LiveDashboardData } from '@/components/ui/blacksync-live-dashboard';
const root=document.getElementById('blacksync-dashboard');
const state=document.getElementById('blacksync-dashboard-data');

if (root && state) {
    const data = JSON.parse(state.textContent || '{}') as LiveDashboardData;
    const summary = root.firstElementChild?.cloneNode(true);

    createRoot(root, {
        onUncaughtError(error) {
            console.error('Dashboard failed to render', error);
            if (summary) root.replaceChildren(summary);
        },
    }).render(<CorbelDashboard storeName="BlackSync CRM" ownerName={data.owner} liveData={data} />);
}
