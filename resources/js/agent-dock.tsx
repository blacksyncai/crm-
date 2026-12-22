import React from 'react';
import { createRoot } from 'react-dom/client';
import AgentDock, { type AgentDockConfig } from '@/components/ui/agent-dock';

const root = document.getElementById('ws-agent');
const config = document.getElementById('ws-agent-config');
if (root && config) {
  createRoot(root).render(<AgentDock config={JSON.parse(config.textContent || '{}') as AgentDockConfig} />);
}
