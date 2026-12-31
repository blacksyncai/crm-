export interface LiveDashboardData {
  workspace?: string | null;
  owner: string; currency: string; leads: number; contacts: number; openCount: number; openValue: number; wonCount: number; wonValue: number; winRate: number | null; dueTasks: number;
  pipelines: {id: number; name: string; count: number; value: number}[];
  months: {label: string; value: number}[];
  recent: {id: number; name: string; url: string; owner: string}[];
  links: {leads: string; opportunities: string; inbox: string; workflows: string; reports: string};
  activity?: {date: string; count: number}[];
  attention?: { label?: string; timezone: string; date: string; items: { label: string; count: number; detail: string; url: string }[]; agenda: {id: number; title: string; type: string; time: string; url: string}[] };
  schedule?: {
    upcoming: {at: string; id: number; title: string; type: string; day: string; time: string; starts_in: string; minutes: number | null; owner: string | null; lead: string | null; lead_url: string | null; join_url: string | null}[];
    calls: {total: number; inbound: number; conversations: number; booked: number; top: {label: string; tone: string; count: number}[]; missed: {number: string; when: string; lead_url: string | null}[]; url: string};
    untouched: {count: number; items: {name: string; owner: string | null; age: string; url: string}[]};
  };
  calendarUrl?: string;
  updated: string;
}
