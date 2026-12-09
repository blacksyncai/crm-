import React from 'react';
import { createRoot } from 'react-dom/client';
import CorbelDashboard from '@/components/ui/corbel-sales-dashboard';
import type { LiveDashboardData } from '@/components/ui/blacksync-live-dashboard';
const root=document.getElementById('blacksync-dashboard');
const state=document.getElementById('blacksync-dashboard-data');
if(root && state){ const data=JSON.parse(state.textContent||'{}') as LiveDashboardData; createRoot(root).render(<CorbelDashboard storeName="BlackSync CRM" ownerName={data.owner} liveData={data}/>); }
