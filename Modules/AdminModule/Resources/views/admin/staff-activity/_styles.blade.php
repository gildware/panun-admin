<style>
.sa-scope{
  --sa-brand:#43466e;--sa-dark:#2f314d;--sa-soft:#eef0f6;
  --sa-ink:#1e293b;--sa-muted:#64748b;--sa-border:#e2e8f0;
  --sa-ai:#6d5dfc;--sa-aisoft:#f1efff;
  --sa-ok:#059669;--sa-oksoft:#ecfdf5;--sa-okb:#a7f3d0;
  --sa-warn:#d97706;--sa-warnsoft:#fffbeb;--sa-warnb:#fde68a;
  --sa-bad:#dc2626;--sa-badsoft:#fef2f2;--sa-badb:#fecaca;
  --sa-info:#0284c7;--sa-infosoft:#f0f9ff;--sa-infob:#bae6fd;
  --sa-slate:#475569;--sa-slatesoft:#f1f5f9;
  color:var(--sa-ink);
  font-size:14px;
  line-height:1.5;
}
.sa-scope *{box-sizing:border-box}

/* Pills & Dots (exact HTML match) */
.sa-pill{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:600;padding:3px 9px;border-radius:99px;white-space:nowrap;line-height:1.35}
.sa-p-ok{background:var(--sa-oksoft);color:var(--sa-ok);border:1px solid var(--sa-okb)}
.sa-p-warn{background:var(--sa-warnsoft);color:var(--sa-warn);border:1px solid var(--sa-warnb)}
.sa-p-bad{background:var(--sa-badsoft);color:var(--sa-bad);border:1px solid var(--sa-badb)}
.sa-p-info{background:var(--sa-infosoft);color:var(--sa-info);border:1px solid var(--sa-infob)}
.sa-p-ai{background:var(--sa-aisoft);color:var(--sa-ai);border:1px solid #ddd6fe}
.sa-p-slate{background:var(--sa-slatesoft);color:var(--sa-slate);border:1px solid #cbd5e1}
.sa-dot{width:8px;height:8px;border-radius:50%;display:inline-block;flex:none}
.sa-d-ok{background:var(--sa-ok)}.sa-d-warn{background:var(--sa-warn)}.sa-d-bad{background:var(--sa-bad)}.sa-d-info{background:var(--sa-info)}.sa-d-slate{background:#64748b}.sa-d-ai{background:var(--sa-ai)}

/* Card / Mockup Chrome (exact HTML match) */
.sa-mock{background:#fff;border:1px solid var(--sa-border);border-radius:14px;overflow:visible;box-shadow:0 6px 20px rgba(15,23,42,.05)}
.sa-mock-bar{background:#f8fafc;border-bottom:1px solid var(--sa-border);border-radius:13px 13px 0 0;padding:11px 16px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.sa-mock-title{font-weight:700;font-size:14.5px;color:var(--sa-dark);display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.sa-mock-badge{font-size:11px;background:var(--sa-aisoft);color:var(--sa-ai);padding:2px 9px;border-radius:6px;font-weight:700}
.sa-mock-body{padding:16px}
.sa-tools{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.sa-btn-outline{display:inline-flex;align-items:center;gap:5px;border:1px solid var(--sa-border);background:#fff;color:var(--sa-dark);border-radius:8px;padding:5px 11px;font-size:12px;font-weight:600;text-decoration:none;cursor:pointer}
.sa-btn-outline:hover{background:#f1f5f9;color:var(--sa-dark);text-decoration:none}
.sa-btn-primary{display:inline-flex;align-items:center;gap:5px;border:none;background:var(--sa-brand);color:#fff;border-radius:8px;padding:6px 13px;font-size:12.5px;font-weight:700;text-decoration:none;cursor:pointer}
.sa-btn-primary:hover{background:var(--sa-dark);color:#fff;text-decoration:none}

/* Live Shift Roster Table (exact HTML match) */
.sa-roster-wrap{overflow-x:auto}
.sa-roster{width:100%;border-collapse:collapse;font-size:13px}
.sa-roster th{text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.04em;color:var(--sa-muted);padding:9px 12px;border-bottom:1px solid var(--sa-border);white-space:nowrap;font-weight:600}
.sa-roster td{padding:10px 12px;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.sa-roster tbody tr:last-child td{border-bottom:none}
.sa-roster tbody tr:hover td{background:#fafbff}
.sa-roster tbody tr.sa-row-alert td{background:#fff5f5}
.sa-roster tbody tr.sa-row-alert:hover td{background:#fee2e2}
.sa-emp{display:flex;align-items:center;gap:9px;text-decoration:none;color:inherit}
.sa-emp:hover{color:var(--sa-brand);text-decoration:none}
.sa-ava{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;font-weight:700;font-size:11.5px;color:#fff;flex:none;overflow:hidden}
.sa-ava img{width:100%;height:100%;object-fit:cover;display:block}
.sa-emp b{display:block;font-size:13px;line-height:1.25;color:var(--sa-dark)}
.sa-emp small{color:var(--sa-muted);font-size:11.5px;display:block}

/* KPI Strip (exact HTML match) */
.sa-kpi-strip{display:grid;grid-template-columns:repeat(6,1fr);gap:10px;margin-bottom:16px}
.sa-kpi-strip.is-4col{grid-template-columns:repeat(4,1fr)}
.sa-review-note-input{border:1px solid var(--sa-border);border-radius:7px;padding:4px 8px;font-size:12px;color:var(--sa-ink);background:#fff;width:160px;max-width:100%}
.sa-review-note-input:focus{outline:none;border-color:var(--sa-brand)}
.sa-kpi{background:#f8fafc;border:1px solid var(--sa-border);border-radius:10px;padding:10px 12px}
.sa-kpi small{display:block;font-size:11px;color:var(--sa-muted);text-transform:uppercase;letter-spacing:.04em;font-weight:600}
.sa-kpi strong{font-size:18px;color:var(--sa-dark);display:block;margin-top:2px;line-height:1.2}
.sa-kpi strong.ok{color:var(--sa-ok)}.sa-kpi strong.bad{color:var(--sa-bad)}.sa-kpi strong.warn{color:var(--sa-warn)}.sa-kpi strong.ai{color:var(--sa-ai)}

/* Gantt Timeline (exact HTML match) */
.sa-gantt-wrap{background:#f8fafc;border:1px solid var(--sa-border);border-radius:12px;padding:14px 16px 12px;margin-bottom:14px}
.sa-gantt-legend{display:flex;gap:14px;flex-wrap:wrap;font-size:12px;color:var(--sa-muted);margin-bottom:10px;align-items:center}
.sa-gantt-legend span{display:inline-flex;align-items:center;gap:5px}
.sa-sw{width:11px;height:11px;border-radius:3px;display:inline-block}

.sa-gantt-track-outer{position:relative;padding-top:30px;padding-bottom:6px;width:100%}
.sa-shift-bracket{position:absolute;top:11px;height:16px;border-left:2px dashed var(--sa-brand);border-right:2px dashed var(--sa-brand);border-top:2px dashed var(--sa-brand);border-radius:4px 4px 0 0;display:flex;justify-content:center;pointer-events:none;z-index:2}
.sa-shift-bracket span{position:sticky;left:12px;right:12px;background:var(--sa-brand);color:#fff;font-size:10.5px;font-weight:700;line-height:1.35;padding:1px 8px;border-radius:99px;transform:translateY(calc(-50% - 1px));white-space:nowrap;height:fit-content}

/* Timeline Zoom Bar & Scrollable Viewport */
.sa-zoom-bar{display:flex;align-items:center;justify-content:space-between;gap:6px 10px;flex-wrap:wrap;padding:4px 8px;margin-bottom:6px;background:#fff;border:1px solid var(--sa-border);border-radius:7px}
.sa-zoom-controls{display:inline-flex;align-items:center;gap:5px;flex-wrap:wrap}
.sa-zoom-stepper{display:inline-flex;align-items:center;border:1px solid var(--sa-border);border-radius:6px;overflow:hidden;background:#fff}
.sa-zoom-btn{display:inline-flex;align-items:center;justify-content:center;height:22px;min-width:24px;padding:0 6px;border:none;background:#fff;color:var(--sa-dark);font-size:12px;font-weight:700;cursor:pointer;font-family:inherit;line-height:1;transition:background .12s,color .12s}
.sa-zoom-btn:hover:not(:disabled){background:#f1f5f9}
.sa-zoom-btn:disabled{opacity:.4;cursor:not-allowed}
.sa-zoom-level{display:inline-flex;align-items:center;justify-content:center;height:22px;min-width:40px;padding:0 6px;border:none;border-left:1px solid var(--sa-border);border-right:1px solid var(--sa-border);background:#f8fafc;color:var(--sa-dark);font-size:11px;font-weight:700;font-variant-numeric:tabular-nums;cursor:pointer;font-family:inherit}
.sa-zoom-level:hover{background:#eef0f6}
.sa-zoom-presets{display:inline-flex;align-items:center;gap:3px;flex-wrap:wrap}
.sa-zoom-pill{display:inline-flex;align-items:center;justify-content:center;gap:4px;height:22px;padding:0 7px;border:1px solid var(--sa-border);border-radius:5px;background:#fff;color:var(--sa-slate);font-size:10.5px;font-weight:600;cursor:pointer;font-family:inherit;line-height:1;white-space:nowrap;transition:background .12s,color .12s,border-color .12s;font-variant-numeric:tabular-nums}
.sa-zoom-pill:hover{background:#f1f5f9;color:var(--sa-dark)}
.sa-zoom-pill.active{background:var(--sa-dark);color:#fff;border-color:var(--sa-dark)}
.sa-zoom-pill.is-accent{border-color:#ddd6fe;background:var(--sa-aisoft);color:var(--sa-ai)}
.sa-zoom-pill.is-accent:hover{background:#e4dfff}
.sa-zoom-pill.is-sync.active{background:var(--sa-ai);border-color:var(--sa-ai);color:#fff}
.sa-zoom-meta{display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;margin-left:auto}
.sa-zoom-range{display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:700;color:var(--sa-dark);background:#f1f5f9;border:1px solid var(--sa-border);border-radius:5px;padding:2px 7px;font-variant-numeric:tabular-nums;white-space:nowrap}
.sa-zoom-range.is-zoomed{background:var(--sa-aisoft);border-color:#ddd6fe;color:var(--sa-ai)}
.sa-zoom-hint{font-size:10.5px;color:var(--sa-muted);white-space:nowrap}

.sa-gantt-viewport{position:relative;overflow-x:auto;overflow-y:hidden;-webkit-overflow-scrolling:touch;scrollbar-width:thin;scrollbar-color:#cbd5e1 transparent;border-radius:7px}
.sa-gantt-viewport::-webkit-scrollbar{height:7px}
.sa-gantt-viewport::-webkit-scrollbar-track{background:#edf2f7;border-radius:99px}
.sa-gantt-viewport::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:99px}
.sa-gantt-viewport::-webkit-scrollbar-thumb:hover{background:#94a3b8}
.sa-gantt-viewport.is-zoomed{cursor:grab}
.sa-gantt-viewport.is-panning,.sa-gantt-viewport.is-panning *{cursor:grabbing !important;user-select:none !important}
.sa-gantt-viewport.is-selecting,.sa-gantt-viewport.is-selecting *{cursor:crosshair !important;user-select:none !important}
.sa-gantt-scroll-pad{padding:0 12px;min-width:100%;box-sizing:border-box}

.sa-gantt-gridlines{position:absolute;top:30px;bottom:16px;left:0;right:0;pointer-events:none;z-index:0}
.sa-gantt-gridlines i{position:absolute;top:0;bottom:0;width:1px;background:rgba(148,163,184,.28)}
.sa-shift-zones{position:absolute;top:30px;bottom:0;left:0;right:0;pointer-events:none;z-index:0}
.sa-shift-zone{position:absolute;top:0;bottom:0;background:rgba(67,70,110,.06);border-left:1.5px dashed rgba(67,70,110,.35);border-right:1.5px dashed rgba(67,70,110,.35)}
.sa-gantt-crosshair{position:absolute;top:22px;bottom:16px;width:1px;background:rgba(67,70,110,.65);pointer-events:none;z-index:6;display:none}
.sa-gantt-crosshair span{position:absolute;top:-18px;left:50%;transform:translateX(-50%);background:var(--sa-dark);color:#fff;font-size:9.5px;font-weight:700;padding:1px 5px;border-radius:4px;white-space:nowrap;font-variant-numeric:tabular-nums;line-height:1.3;box-shadow:0 2px 6px rgba(15,23,42,.18)}
.sa-gantt-crosshair.is-near-left span{left:0;transform:none}
.sa-gantt-crosshair.is-near-right span{left:auto;right:0;transform:none}
.sa-gantt-now{position:absolute;top:26px;bottom:17px;width:2px;margin-left:-1px;background:#2563eb;box-shadow:0 0 0 1px rgba(255,255,255,.85);pointer-events:none;z-index:6}
.sa-gantt-now::before{content:"";position:absolute;top:-4px;left:50%;width:8px;height:8px;margin-left:-4px;border-radius:50%;background:#2563eb;box-shadow:0 0 0 2px #fff}
.sa-gantt-now span{position:absolute;top:100%;left:50%;transform:translateX(-50%);background:#2563eb;color:#fff;font-size:9.5px;font-weight:700;padding:0 5px;border-radius:4px;white-space:nowrap;font-variant-numeric:tabular-nums;line-height:15px;box-shadow:0 0 0 2px #fff}
.sa-gantt-now.is-near-left span{left:0;transform:none}
.sa-gantt-now.is-near-right span{left:auto;right:0;transform:none}
.sa-track-legend .sa-sw.sa-sw-now{width:3px;background:#2563eb;border-radius:2px;margin:0 3px}
.sa-zoom-select-box{position:absolute;top:22px;bottom:16px;background:rgba(109,93,252,.16);border-left:1.5px solid var(--sa-ai);border-right:1.5px solid var(--sa-ai);pointer-events:none;z-index:7;display:none}
.sa-zoom-select-box span{position:absolute;top:-18px;left:50%;transform:translateX(-50%);background:var(--sa-ai);color:#fff;font-size:9.5px;font-weight:700;padding:1px 6px;border-radius:4px;white-space:nowrap;font-variant-numeric:tabular-nums;line-height:1.3;box-shadow:0 2px 6px rgba(109,93,252,.28)}

.sa-gantt-bar{display:flex;height:34px;border-radius:8px;overflow:hidden;border:1px solid #cbd5e1;position:relative;background:#e2e8f0;z-index:1}
.sa-seg{height:100%;position:relative;transition:filter .15s;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:10.5px;font-weight:700;color:#fff;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;min-width:0;padding:0;flex:0 1 auto}
.sa-seg:hover,.sa-seg.is-selected{filter:brightness(.9);outline:2px solid var(--sa-dark);outline-offset:-2px}
.seg-off-out{background:#e2e8f0;color:#64748b}
.seg-late{background:#ef4444}
.seg-active{background:#10b981}
.seg-call{background:#0d9488}
.seg-idle{background:#f59e0b}
.seg-bg{background:#64748b}
.seg-break{background:#06b6d4}
.seg-off-in{background:#dc2626;background-image:repeating-linear-gradient(45deg,rgba(255,255,255,.16) 0 6px,transparent 6px 12px)}
.seg-overtime{background:#15803d;background-image:repeating-linear-gradient(-45deg,rgba(187,247,208,.35) 0 4px,transparent 4px 8px)}
.sa-p-extra{background:#dcfce7;color:#166534;border:1px solid #86efac}
.sa-kpi strong.extra{color:#15803d}
.sa-kpi.is-extra{background:#f0fdf4;border-color:#86efac}
.sa-extra-strip{display:flex;align-items:center;flex-wrap:wrap;gap:6px;margin-top:8px;padding:6px 10px;background:#f0fdf4;border:1px solid #86efac;border-left:3px solid #15803d;border-radius:7px;font-size:11.5px;color:#166534}
.sa-extra-title{display:inline-flex;align-items:center;gap:5px;font-weight:700;margin-right:4px}
.sa-extra-chip{display:inline-flex;align-items:center;gap:5px;padding:1px 7px;background:#fff;border:1px solid #bbf7d0;border-radius:99px;white-space:nowrap;font-variant-numeric:tabular-nums}

/* Synchronized Timeline Track Headers (Title + Description + Legend) */
.sa-track-head{display:flex;align-items:flex-end;justify-content:space-between;gap:6px 14px;flex-wrap:wrap;padding:2px 12px 0;margin-bottom:2px}
.sa-track-head.is-sticky{position:sticky;left:12px;width:var(--sa-vp-inner-w,100%);max-width:100%;padding:7px 0 4px;margin:7px 0 0;z-index:5;background:rgba(248,250,252,.94);border-top:1px dashed rgba(203,213,225,.8)}
.sa-track-head-info{display:flex;flex-direction:column;gap:1px;min-width:0}
.sa-track-head-title{display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:12px;font-weight:700;color:var(--sa-dark);line-height:1.25}
.sa-track-badge{display:inline-flex;align-items:center;font-size:9.8px;font-weight:700;color:var(--sa-brand);background:var(--sa-soft);border:1px solid var(--sa-border);padding:0 6px;border-radius:99px;line-height:1.5;letter-spacing:.01em}
.sa-track-head-desc{font-size:11px;font-weight:400;color:var(--sa-muted);line-height:1.3}
.sa-track-legend{display:inline-flex;align-items:center;gap:4px 10px;flex-wrap:wrap;font-size:11px;font-weight:500;color:var(--sa-muted)}
.sa-track-legend span{display:inline-flex;align-items:center;gap:4px;white-space:nowrap}

/* 2nd Track: Work Engagement (15-min slots) */
.sa-sw-shift{background:#c3c7d8}
.sa-track-row-label{position:sticky;left:12px;width:var(--sa-vp-inner-w,100%);max-width:100%;display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--sa-muted);margin:9px 0 4px;z-index:2}
.sa-eng-track-outer{position:relative;width:100%;margin-top:4px}
.sa-eng-track-outer.has-shifts{padding-top:30px;margin-top:0}
.sa-eng-bar-wrap{position:relative;width:100%}
.sa-eng-bar{display:flex;height:20px;border-radius:6px;overflow:hidden;border:1px solid #cbd5e1;background:#e2e8f0;position:relative;z-index:1}
.sa-shift-bar-hl{position:absolute;top:0;bottom:0;background:#c3c7d8;pointer-events:none;z-index:0}
.sa-eng-slot{position:relative;z-index:1;height:100%;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:9.5px;font-weight:800;color:#fff;border-right:1px solid rgba(255,255,255,.3);transition:filter .12s;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.sa-eng-slot:last-child{border-right:none}
.sa-eng-slot:hover,.sa-eng-slot.is-selected{filter:brightness(.88);outline:2px solid var(--sa-dark);outline-offset:-2px;z-index:2}
.eng-productive{background:#059669}
.eng-browsing{background:#0284c7}
.eng-low{background:#fcd34d;color:#78350f}
.eng-ghost{background:#dc2626;background-image:repeating-linear-gradient(-45deg,rgba(255,255,255,.22) 0 5px,transparent 5px 10px)}
.eng-bg{background:#94a3b8}
.eng-inactive{background:transparent;color:#94a3b8}

/* Detected Behavioral Patterns Banner */
.sa-pattern-strip{background:#fff5f5;border:1px solid var(--sa-badb);border-left:4px solid var(--sa-bad);border-radius:10px;padding:11px 14px;margin-bottom:14px}
.sa-pattern-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px}
.sa-pattern-head b{font-size:13px;color:#991b1b}
.sa-pattern-list{display:flex;flex-direction:column;gap:5px}
.sa-pattern-item{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:12.5px;color:var(--sa-ink)}

.sa-call-pins{position:relative;height:28px;margin-top:6px;z-index:2}
.sa-pin{position:absolute;transform:translateX(-50%);width:22px;height:22px;border-radius:50%;display:grid;place-items:center;font-size:11px;font-weight:700;color:#fff;cursor:pointer;border:2px solid #fff;box-shadow:0 2px 6px rgba(15,23,42,.2);transition:transform .15s;z-index:2}
.sa-pin:hover,.sa-pin.active{transform:translateX(-50%) scale(1.2);z-index:5}
.pin-ok{background:var(--sa-ok)}.pin-warn{background:var(--sa-warn)}.pin-bad{background:var(--sa-bad)}

.sa-axis-shift-strip{position:relative;height:4px;margin-top:4px;background:rgba(203,213,225,.45);border-radius:99px;pointer-events:none;z-index:2}
.sa-axis-shift-seg{position:absolute;top:0;bottom:0;background:var(--sa-brand);border-radius:99px;opacity:.85}
.sa-gantt-axis{position:relative;height:16px;font-size:11px;color:var(--sa-muted);margin-top:2px;font-weight:500;font-variant-numeric:tabular-nums;user-select:none;z-index:1}
.sa-gantt-axis.is-fallback{display:flex;justify-content:space-between;height:auto}
.sa-axis-tick{position:absolute;top:0;transform:translateX(-50%);white-space:nowrap;line-height:1.4}
.sa-axis-tick.is-start{transform:translateX(0)}
.sa-axis-tick.is-end{transform:translateX(-100%)}

.sa-detail-banner{background:#fff;border:1px solid #cbd5e1;border-left:4px solid var(--sa-ai);border-radius:10px;padding:11px 14px;margin-top:10px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;font-size:13px}
.sa-detail-banner b{color:var(--sa-dark)}
.sa-detail-actions{display:flex;gap:6px;align-items:center}
.sa-btn-xs{display:inline-flex;align-items:center;gap:4px;white-space:nowrap;border:1px solid var(--sa-border);background:#fff;border-radius:7px;padding:4px 10px;font-size:12px;font-weight:600;cursor:pointer;font-family:inherit;text-decoration:none;color:var(--sa-dark)}
.sa-btn-xs.ok{background:var(--sa-oksoft);color:var(--sa-ok);border-color:var(--sa-okb)}
.sa-btn-xs.bad{background:var(--sa-badsoft);color:var(--sa-bad);border-color:var(--sa-badb)}
.sa-btn-xs:hover{filter:brightness(.96);text-decoration:none}

/* Events Card + Toolbar + Chronological Events Table */
.sa-events-card{
  border:1px solid var(--sa-border);border-radius:10px;background:#fff;overflow:hidden;
}
.sa-events-toolbar{
  display:flex;align-items:center;justify-content:space-between;gap:8px 12px;
  flex-wrap:wrap;padding:9px 12px;background:#f8fafc;
  border-bottom:1px solid var(--sa-border);
}
.sa-events-heading{display:inline-flex;align-items:center;gap:8px}
.sa-events-heading b{font-size:13.5px;font-weight:700;color:var(--sa-dark)}
.sa-events-filters{display:flex;align-items:center;justify-content:flex-end;gap:6px;flex-wrap:wrap;flex:1 1 auto;min-width:0}
.sa-events-filter-input{width:180px;max-width:100%}
.sa-events-filter-select{min-width:118px;max-width:180px;cursor:pointer}
.sa-scope .sa-events-filters .select2-container,
.sa-scope .sa-tools .select2-container{
  width:auto !important;
  min-width:118px;
  max-width:180px;
}
.sa-scope .sa-tools .select2-container{min-width:150px;max-width:220px}
.sa-scope .sa-events-filters .select2-container .select2-selection--single,
.sa-scope .sa-tools .select2-container .select2-selection--single{
  min-block-size:32px;
  height:32px;
  border:1px solid var(--sa-border) !important;
  border-radius:8px;
}
.sa-scope .sa-events-filters .select2-container .select2-selection--single .select2-selection__rendered,
.sa-scope .sa-tools .select2-container .select2-selection--single .select2-selection__rendered{
  line-height:30px;
  padding-left:8px;
  padding-right:22px;
  font-size:13px;
  color:var(--sa-ink) !important;
}
.sa-scope .sa-events-filters .select2-container .select2-selection--single .select2-selection__arrow,
.sa-scope .sa-tools .select2-container .select2-selection--single .select2-selection__arrow{
  height:30px;
  width:20px;
}
.sa-filters-bar{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:10px}
.sa-filters{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:0}
.sa-events-count{font-size:11.5px;font-weight:600;color:var(--sa-muted);font-variant-numeric:tabular-nums;white-space:nowrap}
.sa-ftab{border:1px solid var(--sa-border);background:#fff;color:var(--sa-slate);border-radius:99px;padding:5px 12px;font-size:12px;font-weight:600;cursor:pointer;font-family:inherit}
.sa-ftab.active{background:var(--sa-dark);color:#fff;border-color:var(--sa-dark)}
.sa-feed{border:1px solid var(--sa-border);border-radius:10px;overflow:hidden;background:#fff}
/* Activity Log (structured rows with highlighted Offline Gaps, Breaks, Idle & Anomalies) */
.sa-log-highlights{
  display:flex;
  align-items:center;
  gap:6px;
  flex-wrap:wrap;
  padding:8px 14px;
  background:#f8fafc;
  border-bottom:1px solid var(--sa-border);
}
.sa-hl-chip{
  display:inline-flex;
  align-items:center;
  gap:5px;
  padding:4px 10px;
  border-radius:99px;
  border:1px solid var(--sa-border);
  background:#fff;
  color:var(--sa-slate);
  font-size:11.5px;
  font-weight:600;
  font-family:inherit;
  cursor:pointer;
  line-height:1.25;
  transition:background .12s,border-color .12s,color .12s,box-shadow .12s;
  font-variant-numeric:tabular-nums;
}
.sa-hl-chip:hover{background:#f1f5f9;border-color:#cbd5e1;color:var(--sa-dark)}
.sa-hl-chip.active{background:var(--sa-dark);border-color:var(--sa-dark);color:#fff;box-shadow:0 1px 4px rgba(15,23,42,.18)}
.sa-hl-chip .sa-hl-dot{width:7px;height:7px;border-radius:50%;flex:none;background:#94a3b8}
.sa-hl-chip .sa-hl-meta{font-size:10.5px;font-weight:700;opacity:.85;padding-left:2px}
.sa-hl-chip.is-empty{opacity:.62}

.sa-hl-chip.tone-offline{background:#fff1f2;border-color:#fecdd3;color:#be123c}
.sa-hl-chip.tone-offline .sa-hl-dot{background:#dc2626}
.sa-hl-chip.tone-offline:hover{background:#ffe4e6;border-color:#fda4af}
.sa-hl-chip.tone-offline.active{background:#dc2626;border-color:#b91c1c;color:#fff}
.sa-hl-chip.tone-offline.active .sa-hl-dot{background:#fff}

.sa-hl-chip.tone-break{background:#ecfeff;border-color:#a5f3fc;color:#0e7490}
.sa-hl-chip.tone-break .sa-hl-dot{background:#0891b2}
.sa-hl-chip.tone-break:hover{background:#cffafe;border-color:#67e8f9}
.sa-hl-chip.tone-break.active{background:#0284c7;border-color:#0369a1;color:#fff}
.sa-hl-chip.tone-break.active .sa-hl-dot{background:#fff}

.sa-hl-chip.tone-idle{background:#fffbeb;border-color:#fde68a;color:#b45309}
.sa-hl-chip.tone-idle .sa-hl-dot{background:#d97706}
.sa-hl-chip.tone-idle:hover{background:#fef3c7;border-color:#fcd34d}
.sa-hl-chip.tone-idle.active{background:#d97706;border-color:#b45309;color:#fff}
.sa-hl-chip.tone-idle.active .sa-hl-dot{background:#fff}

.sa-hl-chip.tone-anomaly{background:#fef2f2;border-color:#fca5a5;color:#991b1b}
.sa-hl-chip.tone-anomaly .sa-hl-dot{background:#991b1b}
.sa-hl-chip.tone-anomaly:hover{background:#fee2e2;border-color:#f87171}
.sa-hl-chip.tone-anomaly.active{background:#991b1b;border-color:#7f1d1d;color:#fff}
.sa-hl-chip.tone-anomaly.active .sa-hl-dot{background:#fff}

.sa-hl-chip.tone-extra{background:#f0fdf4;border-color:#86efac;color:#166534}
.sa-hl-chip.tone-extra .sa-hl-dot{background:#15803d}
.sa-hl-chip.tone-extra:hover{background:#dcfce7;border-color:#4ade80}
.sa-hl-chip.tone-extra.active{background:#15803d;border-color:#166534;color:#fff}
.sa-hl-chip.tone-extra.active .sa-hl-dot{background:#fff}

.sa-hl-sep{width:1px;height:18px;background:#e2e8f0;margin:0 2px;flex:none}

.sa-log-wrap{background:#fff}
.sa-log-head{
  display:grid;
  grid-template-columns:196px 142px minmax(0,1fr) 168px;
  column-gap:12px;
  align-items:center;
  padding:7px 14px 7px 18px;
  background:#f8fafc;
  border-bottom:1px solid var(--sa-border);
  font-size:10.5px;
  font-weight:700;
  text-transform:uppercase;
  letter-spacing:.045em;
  color:var(--sa-muted);
}
.sa-log-head-right{text-align:right}

.sa-log-list{
  list-style:none;
  margin:0;
  padding:0;
  display:flex;
  flex-direction:column;
}
.sa-log-row{
  display:grid;
  grid-template-columns:196px 142px minmax(0,1fr) 168px;
  column-gap:12px;
  align-items:center;
  padding:9px 14px;
  background:#fff;
  border-bottom:1px solid #eef2f6;
  border-left:4px solid transparent;
  transition:background .12s,border-color .12s;
}
.sa-log-row:last-child{border-bottom:none}
.sa-log-row:hover{background:#f8fafc}
.sa-log-row.is-hidden{display:none}

/* Highlighted row treatments: Offline Gaps, Breaks, Idle, Anomalies */
.sa-log-row.is-hl-offline{
  background:linear-gradient(90deg,#fff1f2 0%,#fff7f7 58%,#ffffff 100%);
  border-left-color:#dc2626;
  border-bottom-color:#fecdd3;
  box-shadow:inset 0 1px 0 #ffe4e6;
}
.sa-log-row.is-hl-offline:hover{background:linear-gradient(90deg,#ffe4e6 0%,#fff1f2 62%,#fffafa 100%)}

.sa-log-row.is-hl-break{
  background:linear-gradient(90deg,#ecfeff 0%,#f0f9ff 58%,#ffffff 100%);
  border-left-color:#0284c7;
  border-bottom-color:#bae6fd;
  box-shadow:inset 0 1px 0 #e0f2fe;
}
.sa-log-row.is-hl-break:hover{background:linear-gradient(90deg,#cffafe 0%,#e0f2fe 62%,#f8fdff 100%)}

.sa-log-row.is-hl-idle{
  background:linear-gradient(90deg,#fffbeb 0%,#fefce8 58%,#ffffff 100%);
  border-left-color:#d97706;
  border-bottom-color:#fde68a;
  box-shadow:inset 0 1px 0 #fef3c7;
}
.sa-log-row.is-hl-idle:hover{background:linear-gradient(90deg,#fef3c7 0%,#fffbeb 62%,#fffef7 100%)}

.sa-log-row.is-hl-anomaly{
  background:linear-gradient(90deg,#fef2f2 0%,#fff5f5 60%,#ffffff 100%);
  border-left-color:#991b1b;
  border-bottom-color:#fca5a5;
  box-shadow:inset 0 1px 0 #fee2e2;
}
.sa-log-row.is-hl-anomaly:hover{background:linear-gradient(90deg,#fee2e2 0%,#fef2f2 65%,#fff8f8 100%)}

.sa-log-row.is-hl-extra{
  background:linear-gradient(90deg,#dcfce7 0%,#f0fdf4 58%,#ffffff 100%);
  border-left-color:#15803d;
  border-bottom-color:#bbf7d0;
  box-shadow:inset 0 1px 0 #dcfce7;
}
.sa-log-row.is-hl-extra:hover{background:linear-gradient(90deg,#bbf7d0 0%,#dcfce7 62%,#f7fef9 100%)}

.sa-log-time{
  display:flex;
  flex-direction:column;
  align-items:flex-start;
  justify-content:center;
  gap:3px;
  font-variant-numeric:tabular-nums;
  min-width:0;
}
.sa-log-range{
  display:inline-flex;
  align-items:center;
  gap:4px;
  flex-wrap:wrap;
  font-size:12px;
  font-weight:700;
  color:var(--sa-dark);
  line-height:1.25;
}
.sa-log-start,.sa-log-end{white-space:nowrap}
.sa-log-end.is-now{color:var(--sa-ok)}
.sa-log-sep{color:#94a3b8;font-weight:600}
.sa-log-point{
  font-size:12px;
  font-weight:700;
  color:var(--sa-dark);
  white-space:nowrap;
  line-height:1.25;
}
.sa-log-dur-meta{
  display:inline-flex;
  align-items:center;
  gap:5px;
  flex-wrap:wrap;
  line-height:1.2;
}
.sa-log-dur{
  display:inline-flex;
  align-items:center;
  font-size:10.5px;
  font-weight:700;
  color:var(--sa-brand);
  background:var(--sa-soft);
  border:1px solid var(--sa-border);
  border-radius:99px;
  padding:0.5px 7px;
  white-space:nowrap;
}
.sa-log-row.is-hl-offline .sa-log-dur{background:#fee2e2;border-color:#fca5a5;color:#b91c1c}
.sa-log-row.is-hl-break .sa-log-dur{background:#e0f2fe;border-color:#7dd3fc;color:#0369a1}
.sa-log-row.is-hl-idle .sa-log-dur{background:#fef3c7;border-color:#fcd34d;color:#b45309}
.sa-log-row.is-hl-anomaly .sa-log-dur{background:#fee2e2;border-color:#f87171;color:#991b1b}
.sa-log-row.is-hl-extra .sa-log-dur{background:#dcfce7;border-color:#86efac;color:#166534}
.sa-log-dur-sub{font-size:10.5px;color:var(--sa-muted);white-space:nowrap}

.sa-log-cat{
  display:flex;
  flex-direction:column;
  align-items:flex-start;
  gap:4px;
  min-width:0;
}
.sa-log-cat .sa-dot{background:currentColor}
.sa-log-cat-row{display:flex;align-items:center;gap:4px;flex-wrap:wrap}
.sa-log-subtype{
  font-size:10px;
  font-weight:600;
  color:var(--sa-muted);
  background:#f8fafc;
  border:1px solid var(--sa-border);
  border-radius:5px;
  padding:0.5px 5px;
  line-height:1.3;
  white-space:nowrap;
}
.sa-log-row.is-hl-offline .sa-log-subtype{background:#fff;border-color:#fecdd3;color:#be123c}
.sa-log-row.is-hl-break .sa-log-subtype{background:#fff;border-color:#bae6fd;color:#0369a1}
.sa-log-row.is-hl-idle .sa-log-subtype{background:#fff;border-color:#fde68a;color:#b45309}

.sa-log-main{min-width:0;display:flex;flex-direction:column;gap:4px}
.sa-log-details{font-size:12.5px;color:var(--sa-ink);line-height:1.42;word-break:break-word;overflow-wrap:anywhere}
.sa-log-details a{color:var(--sa-brand);text-decoration:none}
.sa-log-details a:hover{text-decoration:underline}
.sa-log-details code{
  font-size:11px;background:#f1f5f9;color:var(--sa-dark);
  padding:1px 5px;border-radius:4px;white-space:nowrap;
}
.sa-log-tags{display:flex;align-items:center;gap:5px;flex-wrap:wrap}
.sa-log-tag-pill{
  display:inline-flex;align-items:center;gap:3px;
  font-size:10px;font-weight:600;padding:1px 6px;border-radius:5px;
  border:1px solid var(--sa-border);background:#f8fafc;color:var(--sa-muted);
  line-height:1.3;white-space:nowrap;
}
.sa-log-tag-pill.is-offshift{background:#f5f3ff;border-color:#ddd6fe;color:#6d28d9}
.sa-log-tag-pill.is-extra{background:#f0fdf4;border-color:#86efac;color:#166534}
.sa-log-tag-pill.is-mobile{background:#fffbeb;border-color:#fde68a;color:#b45309}

.sa-log-subviews{margin-top:1px;font-size:11px;color:var(--sa-muted)}
.sa-log-subviews summary{
  cursor:pointer;display:inline-flex;align-items:center;gap:4px;
  font-weight:600;color:var(--sa-brand);user-select:none;list-style:none;
}
.sa-log-subviews summary::-webkit-details-marker{display:none}
.sa-log-subviews summary::before{content:'▸';font-size:10px;transition:transform .12s}
.sa-log-subviews[open] summary::before{transform:rotate(90deg)}
.sa-log-subviews summary:hover{text-decoration:underline}
.sa-log-sublist{
  list-style:none;margin:5px 0 1px;padding:5px 6px;
  background:#f8fafc;border:1px solid var(--sa-border);border-radius:6px;
  display:flex;flex-wrap:wrap;gap:4px 6px;font-variant-numeric:tabular-nums;
}
.sa-log-sublist li{
  display:inline-flex;align-items:center;gap:5px;font-size:11px;
  width:auto;margin:0;padding:2px 7px;
  background:#fff;border:1px solid var(--sa-border);border-radius:5px;
}
.sa-log-sub-time{font-weight:600;color:var(--sa-dark);white-space:nowrap}
.sa-log-sub-dur{color:var(--sa-muted);font-size:10.5px;white-space:nowrap}

.sa-log-aside{
  display:flex;
  flex-direction:column;
  align-items:flex-end;
  justify-content:center;
  gap:5px;
  flex:none;
}

.sa-tbl-actions{display:inline-flex;align-items:center;justify-content:flex-end;gap:5px}
.sa-tbl-dur{display:block;font-weight:700;color:var(--sa-dark);font-variant-numeric:tabular-nums}
.sa-tbl-sub{display:block;font-size:10.5px;color:var(--sa-muted);font-variant-numeric:tabular-nums;line-height:1.25;margin-top:1px}
.sa-tbl-muted{color:var(--sa-muted)}
.sa-tbl-dash{color:#94a3b8}
.sa-feed-time{display:block;font-weight:700;color:var(--sa-dark);font-variant-numeric:tabular-nums;font-size:12.5px}
.sa-feed-empty{padding:24px;text-align:center;color:var(--sa-muted);font-size:13px}

/* Inline Pending Away Gaps section on Day Timeline */
.sa-gaps-panel{
  background:#fff;border:1px solid #cbd5e1;border-top:3px solid var(--sa-bad);
  border-radius:12px;padding:0;margin-bottom:18px;overflow:visible;
  box-shadow:0 4px 14px rgba(15,23,42,.05);
}
.sa-gaps-panel.is-done{border-top-color:var(--sa-ok);border-color:var(--sa-okb)}
.sa-gaps-head{
  display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;
  padding:13px 16px;background:#fff;border-bottom:1px solid #e2e8f0;border-radius:10px 10px 0 0;
}
.sa-gaps-panel.is-collapsed .sa-gaps-head{border-bottom:none;border-radius:10px}
.sa-gaps-panel.is-done .sa-gaps-head{background:var(--sa-oksoft);border-bottom-color:var(--sa-okb)}
.sa-gaps-title{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.sa-gaps-title b{font-size:15px;font-weight:800;color:var(--sa-dark)}
.sa-gaps-sub{font-size:12px;color:var(--sa-muted);display:block;margin-top:2px}
.sa-gaps-body{
  background:#f1f5f9;padding:14px 16px;border-radius:0 0 11px 11px;overflow:visible;
}
.sa-gaps-panel.is-done .sa-gaps-body{background:#fff}
.sa-gaps-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;overflow:visible}
.sa-gaps-grid .pk-away-gap-item{margin-top:0}
.sa-gaps-done-msg{font-size:13px;font-weight:600;color:var(--sa-ok);display:flex;align-items:center;gap:6px}
.sa-gap-jump{
  display:inline-flex;align-items:center;gap:5px;border:1px solid var(--sa-badb);
  background:var(--sa-badsoft);color:var(--sa-bad);border-radius:8px;
  padding:5px 11px;font-size:12px;font-weight:700;text-decoration:none;cursor:pointer;
}
.sa-gap-jump:hover{background:#fee2e2;color:#b91c1c;text-decoration:none}

/* Settings layout */
.sa-grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.sa-field{display:flex;flex-direction:column;gap:4px;margin-bottom:10px}
.sa-field label{font-size:12px;font-weight:600;color:var(--sa-slate)}
.sa-input{border:1px solid var(--sa-border);border-radius:8px;padding:7px 10px;font-size:13px;color:var(--sa-ink);background:#fff}

@media(max-width:960px){
  .sa-kpi-strip,.sa-kpi-strip.is-4col{grid-template-columns:repeat(3,1fr)}
  .sa-grid2{grid-template-columns:1fr}
  .sa-gaps-grid{grid-template-columns:1fr}
}
@media(max-width:640px){
  .sa-kpi-strip,.sa-kpi-strip.is-4col{grid-template-columns:repeat(2,1fr)}
}

/* All-employee timelines on /admin/staff-activity */
.sa-board-tl-split{display:grid;grid-template-columns:190px minmax(0,1fr);gap:0 12px;align-items:stretch}
.sa-board-tl-names{display:flex;flex-direction:column;min-width:0;background:#fff}
.sa-board-tl-emp{min-width:0;min-height:92px;padding:9px 4px 9px 0;border-bottom:1px solid #f1f5f9;align-items:center;box-sizing:border-box}
.sa-board-tl-emp b,.sa-board-tl-emp small{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:block}
.sa-board-tl-names-axis{height:22px}
.sa-board-tl-viewport{margin-top:0}
.sa-board-tl-canvas{position:relative;min-width:100%;width:100%}
.sa-board-tl-gridlines{top:0;bottom:22px;left:0;right:0}
.sa-board-tl-canvas .sa-gantt-crosshair,
.sa-board-tl-canvas .sa-zoom-select-box{top:0;bottom:22px}
.sa-board-tl-row{padding:8px 0 9px;border-bottom:1px solid #f1f5f9;min-height:92px;box-sizing:border-box}
.sa-board-tl-row:last-child{border-bottom:none}
.sa-board-tl-tracks{position:relative;min-width:0;padding-top:0}
.sa-board-tl-shift{position:absolute;top:0;bottom:0;border-left:1.5px dashed rgba(67,70,110,.5);border-right:1.5px dashed rgba(67,70,110,.5);background:rgba(67,70,110,.07);pointer-events:none;z-index:2}
.sa-board-tl-now{position:absolute;top:0;bottom:0;width:2px;margin-left:-1px;background:#2563eb;pointer-events:none;z-index:3}
.sa-board-tl-presence-wrap,.sa-board-tl-eng-wrap{position:relative;padding-top:16px}
.sa-board-tl-eng-wrap{margin-top:3px}
.sa-board-tl-tracks .sa-shift-bracket{top:1px;height:13px}
.sa-board-tl-tracks .sa-shift-bracket span{font-size:9px;line-height:1.3;padding:0 6px}
.sa-board-tl-presence{height:22px;border-radius:6px}
.sa-board-tl-presence .sa-seg{font-size:9.5px}
.sa-board-tl-eng{height:14px;border-radius:5px;margin-top:0}
.sa-board-tl-eng .sa-eng-slot{font-size:8.5px}
.sa-board-tl-eng .sa-shift-bar-hl{background:#c3c7d8;z-index:0}
#sa-board-tl-axis{margin-top:6px}
#sa-board-tl-detail{margin-top:10px}
#sa-board-tl-detail[hidden]{display:none !important}
@media(max-width:840px){
  .sa-board-tl-split{grid-template-columns:132px minmax(0,1fr);gap:0 8px}
}

/* Compact Day Timeline (/admin/staff-activity/employee/{id}) */
.sa-timeline-compact{font-size:12.5px;line-height:1.38}
.sa-timeline-compact .sa-mock{border-radius:10px;box-shadow:0 2px 10px rgba(15,23,42,.04)}
.sa-timeline-compact .sa-mock-bar{border-radius:9px 9px 0 0;padding:7px 12px;gap:6px 10px}
.sa-timeline-compact .sa-mock-title{font-size:13.5px;gap:6px}
.sa-timeline-compact .sa-mock-meta{font-size:11.5px;color:var(--sa-muted);font-weight:500}
.sa-timeline-compact .sa-mock-badge{font-size:10.5px;padding:1.5px 7px;border-radius:5px}
.sa-timeline-compact .sa-mock-body{padding:10px 12px}
.sa-timeline-compact .sa-tools{gap:5px}
.sa-timeline-compact .sa-btn-outline,
.sa-timeline-compact .sa-btn-primary,
.sa-timeline-compact .sa-gap-jump{height:27px;padding:0 9px;font-size:11.5px;border-radius:6px;line-height:1}
.sa-timeline-compact .sa-input{height:27px;padding:0 8px;font-size:11.5px;border-radius:6px}
.sa-timeline-compact .sa-pill{font-size:10.5px;padding:1.5px 7px;gap:4px;line-height:1.3}
.sa-timeline-compact .sa-dot{width:6.5px;height:6.5px}

.sa-timeline-compact .sa-kpi-strip{grid-template-columns:repeat(6,minmax(0,1fr));gap:6px;margin-bottom:8px}
.sa-timeline-compact .sa-kpi-strip.is-4col{grid-template-columns:repeat(8,minmax(0,1fr))}
.sa-timeline-compact .sa-kpi{border-radius:7px;padding:6px 8px;min-width:0}
.sa-timeline-compact .sa-kpi small{font-size:9.8px;letter-spacing:.035em;line-height:1.2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sa-timeline-compact .sa-kpi strong{font-size:14.5px;margin-top:2px;line-height:1.15;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sa-timeline-compact .sa-kpi .sa-kpi-sub{display:block;font-size:10.2px;color:var(--sa-muted);line-height:1.2;margin-top:1px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

.sa-timeline-compact .sa-devices-strip{
  display:flex;align-items:center;gap:5px;flex-wrap:wrap;
  padding:4px 8px;margin-bottom:8px;background:#f8fafc;
  border:1px solid var(--sa-border);border-radius:7px;font-size:11px;color:var(--sa-muted);
}
.sa-timeline-compact .sa-devices-strip b{color:var(--sa-dark);font-weight:700}

.sa-timeline-compact .sa-pattern-strip{border-radius:7px;border-left-width:3px;padding:6px 10px;margin-bottom:8px}
.sa-timeline-compact .sa-pattern-head{margin-bottom:4px;gap:6px}
.sa-timeline-compact .sa-pattern-head b{font-size:11.8px}
.sa-timeline-compact .sa-pattern-stats{font-size:11px;color:var(--sa-muted)}
.sa-timeline-compact .sa-pattern-list{gap:3px}
.sa-timeline-compact .sa-pattern-item{gap:6px;font-size:11.5px;line-height:1.35}

.sa-timeline-compact .sa-gantt-wrap{border-radius:9px;padding:8px 11px;margin-bottom:8px}
.sa-timeline-compact .sa-gantt-legend{gap:4px 10px;font-size:10.8px;margin-bottom:6px}
.sa-timeline-compact .sa-gantt-legend span{gap:4px}
.sa-timeline-compact .sa-sw{width:9px;height:9px;border-radius:2px}
.sa-timeline-compact .sa-gantt-track-outer{padding-top:26px;padding-bottom:2px}
.sa-timeline-compact .sa-shift-bracket{top:9px;height:15px}
.sa-timeline-compact .sa-shift-bracket span{font-size:9.8px;line-height:1.35;padding:1px 6px;transform:translateY(calc(-50% - 1px))}
.sa-timeline-compact .sa-gantt-gridlines{top:26px}
.sa-timeline-compact .sa-shift-zones{top:26px}
.sa-timeline-compact .sa-eng-track-outer.has-shifts{padding-top:26px}
.sa-timeline-compact .sa-axis-shift-strip{height:3px;margin-top:3px}
.sa-timeline-compact .sa-gantt-crosshair,
.sa-timeline-compact .sa-zoom-select-box{top:20px}
.sa-timeline-compact .sa-gantt-crosshair span,
.sa-timeline-compact .sa-zoom-select-box span{top:-17px}
.sa-timeline-compact .sa-gantt-bar{height:24px;border-radius:6px}
.sa-timeline-compact .sa-seg{font-size:9.8px;min-width:0}
.sa-timeline-compact .sa-track-head{padding:2px 12px 0;gap:4px 12px;margin-bottom:1px}
.sa-timeline-compact .sa-track-head.is-sticky{padding:6px 0 3px;margin:6px 0 0}
.sa-timeline-compact .sa-track-head-title{font-size:11.5px;gap:5px}
.sa-timeline-compact .sa-track-badge{font-size:9.2px;padding:0 5px}
.sa-timeline-compact .sa-track-head-desc{font-size:10.5px}
.sa-timeline-compact .sa-track-legend{gap:3px 9px;font-size:10.5px}
.sa-timeline-compact .sa-track-row-label{font-size:10px;margin:6px 0 3px}
.sa-timeline-compact .sa-eng-bar{height:15px;border-radius:5px}
.sa-timeline-compact .sa-eng-slot{font-size:8.8px;min-width:0}
.sa-timeline-compact .sa-call-pins{height:20px;margin-top:4px}
.sa-timeline-compact .sa-call-pins.is-empty{height:2px;margin-top:2px}
.sa-timeline-compact .sa-pin{width:18px;height:18px;font-size:9.8px;border-width:1.5px}
.sa-timeline-compact .sa-gantt-axis{font-size:10px;margin-top:1px}
.sa-timeline-compact .sa-detail-banner{border-radius:7px;border-left-width:3px;padding:6px 10px;margin-top:6px;gap:8px;font-size:12px;line-height:1.35}
.sa-timeline-compact .sa-detail-actions{gap:5px;flex-wrap:wrap}
.sa-timeline-compact .sa-review-note-input{height:24px;padding:2px 7px;font-size:11px;border-radius:5px;width:150px}
.sa-timeline-compact .sa-btn-xs{height:24px;padding:0 8px;font-size:11px;border-radius:5px}

.sa-timeline-compact .sa-gaps-panel{border-radius:9px;margin-bottom:10px;border-top-width:2.5px}
.sa-timeline-compact .sa-gaps-head{padding:7px 10px;gap:8px}
.sa-timeline-compact .sa-gaps-panel.is-collapsed .sa-gaps-head{border-radius:8px}
.sa-timeline-compact .sa-gaps-title{gap:6px}
.sa-timeline-compact .sa-gaps-title b{font-size:13px}
.sa-timeline-compact .sa-gaps-sub{font-size:11px;margin-top:1px}
.sa-timeline-compact .sa-gaps-body{padding:8px 10px}
.sa-timeline-compact .sa-gaps-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.sa-timeline-compact .pk-away-gap-item{border-radius:8px}
.sa-timeline-compact .pk-away-gap-box{padding:6px 9px;border-radius:7px 7px 0 0}
.sa-timeline-compact .pk-away-gap-type{font-size:12.5px}
.sa-timeline-compact .pk-away-gap-time{font-size:11px;margin-top:1px}
.sa-timeline-compact .pk-away-gap-box .pk-dur{font-size:11.5px;padding:1.5px 7px;border-radius:6px}
.sa-timeline-compact .pk-away-gap-body{padding:8px 9px}
.sa-timeline-compact .pk-step-lbl{font-size:9.8px;margin-bottom:4px}
.sa-timeline-compact .pk-mode-row{gap:6px}
.sa-timeline-compact .pk-mode-btn{padding:5px 8px;font-size:11.5px;border-radius:6px}
.sa-timeline-compact .pk-related-wrap{margin-top:8px;padding-top:8px}
.sa-timeline-compact .pk-field-lbl{font-size:11px;margin-bottom:3px}
.sa-timeline-compact .pk-dd{margin-bottom:7px}
.sa-timeline-compact .pk-dd-input,
.sa-timeline-compact .pk-away-input{padding:5px 8px;font-size:11.5px;border-radius:6px}
.sa-timeline-compact .pk-dd-input{padding-right:26px}
.sa-timeline-compact textarea.pk-gap-note{min-height:42px}
.sa-timeline-compact .pk-away-gap-foot{margin-top:7px;padding-top:7px}
.sa-timeline-compact .pk-away-save-one{padding:4px 12px;font-size:11.5px;border-radius:6px}

.sa-timeline-compact .sa-events-card{border-radius:8px}
.sa-timeline-compact .sa-events-toolbar{padding:7px 10px;gap:6px 8px}
.sa-timeline-compact .sa-events-heading b{font-size:12.5px}
.sa-timeline-compact .sa-events-filters{gap:4px}
.sa-timeline-compact .sa-events-filter-input{width:136px}
.sa-timeline-compact .sa-events-filter-select{min-width:92px}
.sa-timeline-compact .sa-events-filters .select2-container{min-width:128px;max-width:176px}
.sa-timeline-compact .sa-tools .select2-container{min-width:132px;max-width:190px}
.sa-timeline-compact .sa-events-filters .select2-container .select2-selection--single,
.sa-timeline-compact .sa-tools .select2-container .select2-selection--single{
  min-block-size:27px;
  height:27px;
  border-radius:6px;
}
.sa-timeline-compact .sa-events-filters .select2-container .select2-selection--single .select2-selection__rendered,
.sa-timeline-compact .sa-tools .select2-container .select2-selection--single .select2-selection__rendered{
  line-height:25px;
  font-size:11.5px;
}
.sa-timeline-compact .sa-events-filters .select2-container .select2-selection--single .select2-selection__arrow,
.sa-timeline-compact .sa-tools .select2-container .select2-selection--single .select2-selection__arrow{
  height:25px;
}
.sa-timeline-compact .sa-filters-bar{margin-bottom:6px;gap:6px}
.sa-timeline-compact .sa-filters{gap:4px;margin-bottom:0}
.sa-timeline-compact .sa-events-count{font-size:11px}
.sa-timeline-compact .sa-ftab{padding:3px 9px;font-size:11px}
.sa-timeline-compact .sa-feed{border-radius:8px}
.sa-timeline-compact .sa-log-highlights{padding:6px 10px;gap:4px}
.sa-timeline-compact .sa-hl-chip{padding:3px 7.5px;font-size:10.8px;gap:4px}
.sa-timeline-compact .sa-hl-chip .sa-hl-meta{font-size:10px}
.sa-timeline-compact .sa-log-head{
  grid-template-columns:182px 132px minmax(0,1fr) 154px;
  column-gap:10px;
  padding:6px 10px 6px 14px;
  font-size:10px;
}
.sa-timeline-compact .sa-log-row{
  grid-template-columns:182px 132px minmax(0,1fr) 154px;
  column-gap:10px;
  padding:7px 10px;
}
.sa-timeline-compact .sa-log-range,
.sa-timeline-compact .sa-log-point{font-size:11.3px}
.sa-timeline-compact .sa-log-dur{font-size:9.8px;padding:0 6px}
.sa-timeline-compact .sa-log-dur-sub{font-size:9.8px}
.sa-timeline-compact .sa-log-details{font-size:12px;line-height:1.36}
.sa-timeline-compact .sa-log-subtype{font-size:9.5px;padding:0.5px 5px}
.sa-timeline-compact .sa-feed-time{font-size:11.5px;white-space:nowrap}
.sa-timeline-compact .sa-tbl-dur{font-size:11.5px}
.sa-timeline-compact .sa-tbl-sub{font-size:10px}
.sa-timeline-compact .sa-feed-empty{padding:16px;font-size:12px}

@media(max-width:1240px){
  .sa-timeline-compact .sa-kpi-strip.is-4col{grid-template-columns:repeat(4,minmax(0,1fr))}
  .sa-timeline-compact .sa-gaps-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:960px){
  .sa-timeline-compact .sa-kpi-strip,
  .sa-timeline-compact .sa-kpi-strip.is-4col{grid-template-columns:repeat(3,minmax(0,1fr))}
  .sa-timeline-compact .sa-gaps-grid{grid-template-columns:1fr}
}
@media(max-width:840px){
  .sa-log-head,.sa-timeline-compact .sa-log-head{display:none}
  .sa-log-row,.sa-timeline-compact .sa-log-row{
    grid-template-columns:minmax(0,1fr) auto;
    row-gap:5px;
    column-gap:8px;
    align-items:start;
    padding:9px 11px;
  }
  .sa-log-time{grid-column:1;grid-row:1}
  .sa-log-aside{grid-column:2;grid-row:1;align-items:flex-end}
  .sa-log-cat{grid-column:1 / -1;grid-row:2;flex-direction:row;align-items:center;flex-wrap:wrap}
  .sa-log-main{grid-column:1 / -1;grid-row:3}
}
@media(max-width:640px){
  .sa-timeline-compact .sa-kpi-strip,
  .sa-timeline-compact .sa-kpi-strip.is-4col{grid-template-columns:repeat(2,minmax(0,1fr))}
  .sa-zoom-hint{display:none}
}
</style>
