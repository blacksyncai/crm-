export interface LiveDashboardData {
  owner: string; currency: string; leads: number; contacts: number; openCount: number; openValue: number; wonCount: number; wonValue: number; winRate: number | null; dueTasks: number;
  pipelines: {id: number; name: string; count: number; value: number}[];
  months: {label: string; value: number}[];
  recent: {id: number; name: string; url: string; owner: string}[];
  links: {leads: string; opportunities: string; inbox: string; workflows: string; reports: string};
  activity?: {date: string; count: number}[];
  attention?: { timezone: string; date: string; items: { label: string; count: number; detail: string; url: string }[]; agenda: {id: number; title: string; type: string; time: string; url: string}[] };
  updated: string;
}
