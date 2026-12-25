import React from 'react';
import { createRoot } from 'react-dom/client';
import AgentDock, { type AgentDockConfig } from '@/components/ui/agent-dock';
import JarvisPilot, { type PilotConfig } from '@/components/ui/jarvis-pilot';

const root = document.getElementById('ws-agent');
const config = document.getElementById('ws-agent-config');
if (root && config) {
  const settings = JSON.parse(config.textContent || '{}') as AgentDockConfig & Partial<PilotConfig>;
  // Jarvis on screen lives on the top page only; staged CRM pages are what he works on.
  const pilot = settings.pilotUrl && window.top === window.self ? <JarvisPilot config={settings as PilotConfig} /> : null;
  createRoot(root).render(<><AgentDock config={settings} />{pilot}</>);
}
