import { useState } from 'react';
import { motion, MotionConfig, useReducedMotion } from 'motion/react';
import { ArrowUpRight, Banknote, ChartColumn, CheckCheck, Download, Moon, Sun, Users, Workflow } from 'lucide-react';

export interface LiveDashboardData {
  owner: string; currency: string; leads: number; contacts: number; openCount: number; openValue: number; wonCount: number; wonValue: number; winRate: number | null; dueTasks: number;
  pipelines: {id: number; name: string; count: number; value: number}[];
  months: {label: string; value: number}[];
  recent: {id: number; name: string; url: string; owner: string}[];
  links: {leads: string; opportunities: string; inbox: string; workflows: string; reports: string};
  updated: string;
}
export default function BlackSyncLiveDashboard({data}: {data: LiveDashboardData}) {
  const [dark,setDark] = useState(false);
  const [metric,setMetric] = useState<'value'|'count'>('value');
  const reduce=useReducedMotion();
  const money=(value:number)=>new Intl.NumberFormat(undefined,{style:'currency',currency:data.currency,maximumFractionDigits:0}).format(value);
  const max=Math.max(1,...data.months.map(x=>x.value));
  const path=data.months.map((month,i)=>`${i===0?'M':'L'} ${20+i*680/Math.max(1,data.months.length-1)} ${180-month.value/max*145}`).join(' ');
  const exportData=()=>{
    const quote=(v:unknown)=>'"'+String(v).replaceAll('"','""')+'"';
    const csv=['Pipeline,Opportunities,Value',...data.pipelines.map(p=>[p.name,p.count,p.value].map(quote).join(','))].join('\r\n');
    const url=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'}));
    const a=document.createElement('a');a.href=url;a.download='blacksync-pipeline.csv';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
  };
  const tiles=[{label:'Open pipeline',value:money(data.openValue),note:`${data.openCount} open opportunities`,icon:Banknote,tone:'#e9f2fa'}, {label:'Won revenue',value:money(data.wonValue),note:`${data.wonCount} won opportunities · all time`,icon:CheckCheck,tone:'#eaf4ee'}, {label:'Companies',value:data.leads.toLocaleString(),note:`${data.contacts} contact records`,icon:Users,tone:'#fff4dd'}, {label:'Win rate',value:data.winRate===null?'—':data.winRate+'%',note:'Won ÷ closed opportunities',icon:ChartColumn,tone:'#fbece6'}];
  return <MotionConfig reducedMotion="user"><div className={'bs-dashboard'+(dark?' dark':'')}>
    <div className="bs-dash-head"><div><p className="bs-dash-muted" style={{marginBottom:5}}>BLACKSYNC · SALES WORKSPACE</p><h1>Your business, at a glance.</h1><p className="bs-dash-muted" style={{marginTop:7}}>Welcome back, {data.owner}. Here’s your live CRM.</p></div><div className="flex gap-2"><button className="bs-dash-action" onClick={()=>setDark(!dark)} aria-label={dark?'Use light theme':'Use dark theme'}>{dark?<Sun size={15}/>:<Moon size={15}/>}</button><button className="bs-dash-action" onClick={exportData}><Download size={15}/>Export</button><a className="bs-dash-action" href={data.links.reports}>Reports<ArrowUpRight size={15}/></a></div></div>
    <div className="bs-dash-grid">{tiles.map((tile,i)=><motion.section key={tile.label} className="bs-dash-card bs-dash-kpi" style={dark?{}:{background:tile.tone}} initial={reduce?false:{opacity:0,y:12}} animate={{opacity:1,y:0}} transition={{delay:i*.05}}><div className="flex justify-between items-center"><span>{tile.label}</span><tile.icon size={17} opacity={.55}/></div><strong>{tile.value}</strong><p className="bs-dash-muted">{tile.note}</p></motion.section>)}
      <section className="bs-dash-card bs-dash-chart"><div className="flex justify-between gap-4 items-start"><div><h2>Pipeline value created</h2><p className="bs-dash-muted" style={{marginTop:4}}>Actual opportunity creation dates · last 12 months</p></div><ChartColumn size={17}/></div><svg viewBox="0 0 720 210" role="img" aria-label="Monthly created pipeline value"><defs><linearGradient id="bs-live-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stopColor="#de835e" stopOpacity=".35"/><stop offset="100%" stopColor="#de835e" stopOpacity="0"/></linearGradient></defs>{[35,85,135,180].map(y=><line key={y} x1={20} x2={700} y1={y} y2={y} stroke="var(--border)" strokeDasharray="4 5"/>)}<path d={path+' L 700 180 L 20 180 Z'} fill="url(#bs-live-fill)"/><motion.path d={path} fill="none" stroke="#d86840" strokeWidth={3} initial={{pathLength:reduce?1:0}} animate={{pathLength:1}} transition={{duration:.8}}/>{data.months.map((m,i)=><text key={m.label} x={20+i*680/Math.max(1,data.months.length-1)} y={205} fill="#8791a0" fontSize={10} textAnchor="middle">{m.label}</text>)}</svg></section>
      <section className="bs-dash-card bs-dash-side"><div className="flex justify-between items-center"><h2>Your next moves</h2><Workflow size={17}/></div><a className="bs-dash-row" href={data.links.inbox}><span style={{fontSize:36,fontWeight:650}}>{data.dueTasks}</span><span>Follow-ups due<small className="bs-dash-muted" style={{display:'block'}}>Today and overdue</small></span><ArrowUpRight size={16}/></a><a className="bs-dash-row" href={data.links.opportunities}><span style={{flex:1}}>Work your pipeline</span><ArrowUpRight size={16}/></a><a className="bs-dash-row" href={data.links.workflows}><span style={{flex:1}}>Manage workflows</span><ArrowUpRight size={16}/></a><p className="bs-dash-muted" style={{marginTop:16}}>Your pipeline, tasks and team activity in one workspace.</p></section>
      <section className="bs-dash-card bs-dash-side"><div className="flex justify-between items-center gap-2"><h2>Pipeline mix</h2><div className="bs-dash-pills"><button aria-pressed={metric==='value'} onClick={()=>setMetric('value')}>Value</button><button aria-pressed={metric==='count'} onClick={()=>setMetric('count')}>Deals</button></div></div>{data.pipelines.map(p=>{const value=metric==='value'?p.value:p.count;const top=Math.max(1,...data.pipelines.map(x=>metric==='value'?x.value:x.count));return <div key={p.id} style={{marginTop:18}}><div className="flex justify-between gap-2"><a href={data.links.opportunities+'?pipeline='+p.id}>{p.name}</a><b>{metric==='value'?money(value):value}</b></div><div className="bs-dash-bar"><motion.div initial={{width:0}} animate={{width:Math.max(0,value/top*100)+'%'}}/></div></div>})}</section>
      <section className="bs-dash-card bs-dash-chart"><div className="flex justify-between items-center"><h2>Recently updated leads</h2><a className="bs-dash-muted" href={data.links.leads}>View all<ArrowUpRight size={13}/></a></div>{data.recent.length?data.recent.map(lead=><div className="bs-dash-row" key={lead.id}><span className="ws-avatar is-sm">{lead.name.slice(0,1)}</span><a href={lead.url} data-ws-record-link>{lead.name}</a><span className="bs-dash-muted">{lead.owner}</span><ArrowUpRight size={14}/></div>):<p className="bs-dash-muted" style={{marginTop:20}}>Your leads will appear here when you add or import them.</p>}</section>
    </div><p className="bs-dash-muted" style={{marginTop:18}}>Updated {new Date(data.updated).toLocaleString()} · {data.currency}</p>
  </div></MotionConfig>;
}
