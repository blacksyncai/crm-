<style>
.cu-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:0 0 16px}
.cu-stat{background:var(--cb-glass,#fff);border:1px solid var(--cb-rim,#e5e7eb);border-radius:18px;padding:14px 16px;min-height:92px;display:flex;flex-direction:column;gap:4px;position:relative;overflow:hidden}
.cu-stat small{font-size:11.5px;color:var(--cb-muted,#6b7280);font-weight:600;letter-spacing:.01em}
.cu-stat b{font-size:25px;font-weight:650;letter-spacing:-.03em;line-height:1.15;font-variant-numeric:tabular-nums}
.cu-stat span{font-size:11.5px;color:var(--cb-muted,#6b7280)}
.cu-stat.is-warn b{color:var(--cb-down,#b42318)}
.cu-spark{display:flex;align-items:flex-end;gap:4px;height:30px;margin-top:auto}
.cu-spark i{flex:1;background:var(--cb-primary-soft,#dbeafe);border-radius:4px 4px 2px 2px;min-height:3px;position:relative}
.cu-spark i.is-now{background:var(--cb-primary,#2563eb)}
.cu-spark i:hover::after{content:attr(data-tip);position:absolute;bottom:calc(100% + 4px);left:50%;transform:translateX(-50%);white-space:nowrap;font-size:11px;font-style:normal;background:var(--cb-pill,#111);color:var(--cb-on-pill,#fff);padding:3px 7px;border-radius:7px;z-index:2}
.cu-chips{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 12px}
.cu-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 11px;border-radius:999px;border:1px solid var(--cb-line,#e5e7eb);font-size:12px;font-weight:600;color:var(--cb-muted,#6b7280);text-decoration:none;background:transparent}
.cu-chip em{font-style:normal;font-weight:600;opacity:.75;font-variant-numeric:tabular-nums}
.cu-chip.is-on{background:var(--cb-pill,#111);color:var(--cb-on-pill,#fff);border-color:transparent}
.cu-table td{vertical-align:middle}
.cu-table th a{color:inherit;text-decoration:none;white-space:nowrap}
.cu-table th a:hover{text-decoration:underline}
.cu-table .is-num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.cu-name{display:flex;flex-direction:column;gap:1px;min-width:180px}
.cu-name a{font-weight:600}
.cu-name small{color:var(--cb-muted,#6b7280);font-size:11.5px}
.cu-pill{display:inline-block;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:600;background:var(--cb-well,#f3f4f6);color:var(--cb-muted,#4b5563);white-space:nowrap}
.cu-pill.is-active{background:var(--cb-up-soft,#dcfce7);color:var(--cb-up,#15803d)}
.cu-pill.is-risk{background:var(--cb-down-soft,#fee2e2);color:var(--cb-down,#b42318)}
.cu-pill.is-new{background:var(--cb-primary-soft,#dbeafe);color:var(--cb-primary-ink,#1d4ed8)}
select.cu-inline,input.cu-inline{border:1px solid transparent;background:transparent;border-radius:9px;padding:5px 7px;font:inherit;font-size:12.5px;color:inherit;max-width:100%}
select.cu-inline{font-weight:600;padding-right:4px;cursor:pointer}
select.cu-inline.is-active{background:var(--cb-up-soft,#dcfce7);color:var(--cb-up,#15803d)}
select.cu-inline.is-risk{background:var(--cb-down-soft,#fee2e2);color:var(--cb-down,#b42318)}
select.cu-inline.is-new{background:var(--cb-primary-soft,#dbeafe);color:var(--cb-primary-ink,#1d4ed8)}
select.cu-inline.is-muted{background:var(--cb-well,#f3f4f6);color:var(--cb-muted,#4b5563)}
input.cu-inline:hover,select.cu-inline:hover{border-color:var(--cb-line-2,#d1d5db)}
input.cu-inline:focus{border-color:var(--cb-primary,#2563eb);background:var(--cb-glass-2,#fff);outline:none}
.cu-money{width:110px;text-align:right;font-variant-numeric:tabular-nums;font-weight:600}
.cu-money::placeholder{color:var(--cb-muted,#9ca3af);font-weight:500}
.cu-date{width:132px}
.cu-cur{color:var(--cb-muted,#6b7280);font-weight:600;font-size:12.5px;margin-right:-4px}
.cu-top a{white-space:nowrap}
.cu-src{font-size:10.5px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:var(--cb-muted,#6b7280);margin-left:4px}
.cu-sub{display:block;font-size:11px;color:var(--cb-muted,#6b7280);font-weight:500}
.cu-saved{outline:2px solid var(--cb-up,#16a34a)!important;outline-offset:1px;transition:outline-color .6s}
.cu-error{outline:2px solid var(--cb-down,#dc2626)!important}
.cu-actions{display:flex;gap:6px;justify-content:flex-end}
.cu-dialog{border:1px solid var(--cb-rim,#e5e7eb);border-radius:22px;padding:0;width:min(440px,calc(100vw - 24px));background:var(--cb-glass-2,#fff);color:var(--cb-text,#111);box-shadow:0 24px 60px rgba(0,0,0,.25)}
.cu-dialog::backdrop{background:rgba(12,16,24,.5)}
.cu-dialog form{display:flex;flex-direction:column;gap:12px;padding:20px}
.cu-dialog h2{font-size:18px;font-weight:650;margin:0}
.cu-dialog p{margin:0;color:var(--cb-muted,#6b7280);font-size:12.5px}
.cu-dialog label{display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:600}
.cu-dialog .cu-row{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.cu-dialog footer{display:flex;justify-content:flex-end;gap:8px;margin-top:4px}
.cu-import{border:1px solid var(--cb-rim,#e5e7eb);border-radius:20px;background:var(--cb-glass,#fff);padding:16px;margin:0 0 16px}
.cu-import h2{font-size:16px;margin:0 0 4px}
.cu-import table{margin:10px 0}
.cu-import .is-warn{color:var(--cb-down,#b42318);font-size:11.5px}
.cu-empty{padding:28px 18px;text-align:center;color:var(--cb-muted,#6b7280)}
.cu-empty b{display:block;font-size:15px;color:var(--cb-text,#111);margin-bottom:4px}
.cu-flash{padding:10px 14px;border-radius:14px;background:var(--cb-up-soft,#dcfce7);color:var(--cb-up,#15803d);font-weight:600;font-size:13px;margin:0 0 12px}
.cu-flash.is-error{background:var(--cb-down-soft,#fee2e2);color:var(--cb-down,#b42318)}
.cu-top{display:grid;grid-template-columns:1fr;gap:6px;margin-top:2px}
.cu-top a{display:flex;justify-content:space-between;gap:8px;font-size:12px;text-decoration:none;color:inherit}
.cu-top a span{color:var(--cb-text,#111);font-weight:600}
.cu-detail-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(280px,1fr);gap:16px;align-items:start}
.cu-card{background:var(--cb-glass,#fff);border:1px solid var(--cb-rim,#e5e7eb);border-radius:20px;overflow:hidden;margin-bottom:16px}
.cu-card>header{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:13px 16px;border-bottom:1px solid var(--cb-line,#eee);font-weight:650;font-size:13.5px}
.cu-card>div,.cu-card>form{padding:14px 16px}
.cu-card .ws-table{margin:0}
.cu-fields{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.cu-fields label{display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:600}
.cu-fields .is-wide{grid-column:1/-1}
.cu-bars{display:flex;align-items:flex-end;gap:6px;height:110px;padding-top:18px}
.cu-bars div{flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;height:100%;justify-content:flex-end}
.cu-bars i{width:100%;background:var(--cb-primary-soft,#dbeafe);border-radius:5px 5px 2px 2px;min-height:2px;position:relative}
.cu-bars i.is-now{background:var(--cb-primary,#2563eb)}
.cu-bars small{font-size:10.5px;color:var(--cb-muted,#6b7280)}
.cu-bars i:hover::after{content:attr(data-tip);position:absolute;bottom:calc(100% + 4px);left:50%;transform:translateX(-50%);white-space:nowrap;font-size:11px;background:var(--cb-pill,#111);color:var(--cb-on-pill,#fff);padding:3px 7px;border-radius:7px}
.cu-reasons{margin:0;padding-left:18px;font-size:13px}
.cu-health{display:inline-flex;align-items:center;gap:6px;font-weight:650}
.cu-health::before{content:"";width:8px;height:8px;border-radius:50%;background:var(--cb-muted,#9ca3af)}
.cu-health.is-ok::before{background:var(--cb-up,#16a34a)}
.cu-health.is-warn::before{background:var(--cb-down,#dc2626)}
@media(max-width:900px){.cu-detail-grid{grid-template-columns:1fr}.cu-hide-sm{display:none}.cu-money{width:90px}}
</style>
