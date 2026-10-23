import React, { useCallback, useEffect, useState } from 'react'
import { 
  Activity, 
  BarChart3, 
  Bell, 
  CheckCircle2, 
  Clock, 
  FileText, 
  Globe2, 
  Monitor, 
  MousePointerClick, 
  Percent, 
  RefreshCw, 
  Send, 
  Smartphone, 
  TrendingDown, 
  Users 
} from 'lucide-react'
import { Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { SearchableSelect } from '../components/ui/searchable-select.jsx'

const emptyData = {
  range: { days: 30, from: '', to: '' },
  summary: { 
    visits: 0, 
    unique_visitors: 0, 
    pages: 0,
    avg_duration_seconds: 0,
    avg_scroll_depth: 0,
    form_interactions: 0,
    form_abandonment_rate: 0,
    active_subscribers: 0,
  },
  trend: [],
  top_pages: [],
  sources: [],
  devices: [],
  referrers: [],
  scroll_quartiles: { '0_25': 0, '26_50': 0, '51_75': 0, '76_100': 0 },
  form_summary: { total: 0, submitted: 0, abandoned: 0, abandonment_rate: 0, forms: [] },
}

function number(value) {
  return new Intl.NumberFormat('en-NG').format(Number(value || 0))
}

function formatDuration(seconds) {
  const s = Math.round(Number(seconds || 0))
  if (s < 60) return `${s}s`
  const m = Math.floor(s / 60)
  const remaining = s % 60
  return `${m}m ${remaining}s`
}

function pageLabel(path) {
  if (path === '/') return 'Home page'
  return String(path || '').replace(/^\//, '').replace(/\.html$/, '').replace(/[-_]/g, ' ') || 'Unknown page'
}

function dateLabel(value, options = { month: 'short', day: 'numeric' }) {
  if (!value) return '—'
  return new Intl.DateTimeFormat('en-NG', options).format(new Date(`${value}T00:00:00`))
}

function Metric({ icon: Icon, label, value, detail }) {
  return (
    <div className="metric site-analytics-metric">
      <div className="site-analytics-metric-head">
        <span>{label}</span>
        <Icon size={16} aria-hidden="true" />
      </div>
      <strong>{value}</strong>
      <small>{detail}</small>
    </div>
  )
}

function BreakdownList({ items, label, valueKey, emptyLabel = 'No data yet' }) {
  const max = Math.max(...items.map((item) => Number(item.visits || 0)), 1)

  return (
    <div className="site-analytics-breakdown-list">
      {items.length ? items.map((item) => {
        const value = Number(item.visits || 0)
        return (
          <div className="site-analytics-breakdown-row" key={`${label}-${item[valueKey]}`}>
            <div className="site-analytics-breakdown-copy">
              <span>{label === 'page' ? pageLabel(item[valueKey]) : item[valueKey]}</span>
              <strong>{number(value)}</strong>
            </div>
            <div className="site-analytics-breakdown-track" aria-hidden="true">
              <span style={{ width: `${Math.max(8, (value / max) * 100)}%` }} />
            </div>
          </div>
        )
      }) : <p className="empty">{emptyLabel}</p>}
    </div>
  )
}

function TrendTooltip({ active, payload, label }) {
  if (!active || !payload?.length) return null

  return (
    <div className="site-analytics-tooltip">
      <strong>{dateLabel(label, { weekday: 'short', month: 'short', day: 'numeric' })}</strong>
      <span>{number(payload[0]?.value)} page views</span>
      <span>{number(payload[1]?.value)} unique visitors</span>
    </div>
  )
}

export default function SiteAnalyticsSection({ api }) {
  const [days, setDays] = useState(30)
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [activeTab, setActiveTab] = useState('traffic') // 'traffic', 'forms', 'engagement', 'push'

  // Push Broadcast Form State
  const [pushForm, setPushForm] = useState({
    title: '',
    body: '',
    url: '/',
    target: 'all',
  })
  const [pushSubscribers, setPushSubscribers] = useState(null)
  const [pushSending, setPushSending] = useState(false)
  const [pushNotice, setPushNotice] = useState('')

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const [analyticsRes, pushRes] = await Promise.allSettled([
        api(`/analytics/site-visits?days=${days}`),
        api('/web-push/subscribers'),
      ])

      if (analyticsRes.status === 'fulfilled') {
        setData(analyticsRes.value.data || emptyData)
      } else {
        setError(analyticsRes.reason?.message || 'Unable to load site analytics.')
      }

      if (pushRes.status === 'fulfilled') {
        setPushSubscribers(pushRes.value.data || null)
      }
    } catch (requestError) {
      setError(requestError.message || 'Unable to load site analytics.')
    } finally {
      setLoading(false)
    }
  }, [api, days])

  useEffect(() => {
    load()
  }, [load])

  async function handleSendPush(e) {
    e.preventDefault()
    if (!pushForm.title.trim() || !pushForm.body.trim()) {
      return
    }

    setPushSending(true)
    setPushNotice('')
    try {
      const response = await api('/web-push/send', {
        method: 'POST',
        body: JSON.stringify(pushForm),
      })
      setPushNotice(response.message || 'Push broadcast sent successfully.')
      setPushForm({ title: '', body: '', url: '/', target: 'all' })
      load()
    } catch (err) {
      setError(err.message || 'Failed to dispatch push notification broadcast.')
    } finally {
      setPushSending(false)
    }
  }

  const analytics = data || emptyData
  const summary = analytics.summary || emptyData.summary
  const trend = analytics.trend || []
  const formSummary = analytics.form_summary || emptyData.form_summary
  const scrollQuartiles = analytics.scroll_quartiles || emptyData.scroll_quartiles
  const totalScrollVisits = Object.values(scrollQuartiles).reduce((a, b) => a + Number(b), 0) || 1

  return (
    <div className="tab-pane-stack animated-fade-in site-analytics-screen">
      <section className="panel site-analytics-hero">
        <div className="panel-heading">
          <div className="heading-with-icon">
            <Activity className="panel-icon orange" aria-hidden="true" />
            <div>
              <span className="eyebrow">Public site intelligence</span>
              <h2>Site visitation & engagement analytics</h2>
              <span>
                {analytics.range.from ? `${dateLabel(analytics.range.from)} – ${dateLabel(analytics.range.to)}` : 'Waiting for data'}
              </span>
            </div>
          </div>
          <div className="site-analytics-controls">
            <label className="site-analytics-range">
              <span>Window</span>
              <SearchableSelect value={days} onChange={(event) => setDays(Number(event.target.value))} aria-label="Analytics time window">
                <option value="7">Last 7 days</option>
                <option value="30">Last 30 days</option>
                <option value="90">Last 90 days</option>
              </SearchableSelect>
            </label>
            <button type="button" className="ghost refresh-btn" onClick={load} disabled={loading}>
              <RefreshCw size={14} className={loading ? 'spin' : ''} aria-hidden="true" />
              <span>{loading ? 'Refreshing…' : 'Refresh'}</span>
            </button>
          </div>
        </div>
        <p className="site-analytics-privacy"><Globe2 size={14} aria-hidden="true" /> First-party, aggregate-only reporting. No raw IP addresses, passwords, or customer identity are stored.</p>
      </section>

      {error ? <div className="notice notice-error" role="alert">{error}</div> : null}
      {pushNotice ? <div className="notice notice-success" role="status"><CheckCircle2 size={16} /> {pushNotice}</div> : null}

      <div className="metric-grid site-analytics-metrics" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))' }}>
        <Metric icon={BarChart3} label="Page views" value={number(summary.visits)} detail="All tracked page loads" />
        <Metric icon={Users} label="Unique visitors" value={number(summary.unique_visitors)} detail="Anonymous sessions" />
        <Metric icon={Clock} label="Avg. Time on page" value={formatDuration(summary.avg_duration_seconds)} detail="Active tab duration" />
        <Metric icon={Percent} label="Avg. Scroll depth" value={`${summary.avg_scroll_depth || 0}%`} detail="Vertical page depth" />
        <Metric icon={TrendingDown} label="Form Drop-off" value={`${summary.form_abandonment_rate || 0}%`} detail={`${summary.form_interactions || 0} form sessions`} />
        <Metric icon={Bell} label="Push subscribers" value={number(summary.active_subscribers || pushSubscribers?.total_subscribers || 0)} detail="Active browser tokens" />
      </div>

      {/* Navigation Sub-Tabs */}
      <div className="section-tabs" style={{ display: 'flex', gap: '8px', borderBottom: '1px solid var(--line-soft)', paddingBottom: '8px' }}>
        <button 
          type="button" 
          className={`tab-btn ${activeTab === 'traffic' ? 'active' : 'ghost'}`}
          onClick={() => setActiveTab('traffic')}
        >
          <BarChart3 size={15} /> Traffic & Trends
        </button>
        <button 
          type="button" 
          className={`tab-btn ${activeTab === 'forms' ? 'active' : 'ghost'}`}
          onClick={() => setActiveTab('forms')}
        >
          <FileText size={15} /> Form Drop-offs ({formSummary.forms?.length || 0})
        </button>
        <button 
          type="button" 
          className={`tab-btn ${activeTab === 'engagement' ? 'active' : 'ghost'}`}
          onClick={() => setActiveTab('engagement')}
        >
          <MousePointerClick size={15} /> Scroll & Duration
        </button>
        <button 
          type="button" 
          className={`tab-btn ${activeTab === 'push' ? 'active' : 'ghost'}`}
          onClick={() => setActiveTab('push')}
        >
          <Bell size={15} /> Web Push Broadcasts
        </button>
      </div>

      {/* TAB 1: TRAFFIC & TRENDS */}
      {activeTab === 'traffic' && (
        <>
          <div className="site-analytics-main-grid">
            <section className="panel site-analytics-chart-panel">
              <div className="panel-heading">
                <div className="heading-with-icon">
                  <BarChart3 className="panel-icon orange" aria-hidden="true" />
                  <div>
                    <h2>Traffic trend</h2>
                    <span>Page views and anonymous visitors by day</span>
                  </div>
                </div>
              </div>
              {trend.length ? (
                <>
                  <div className="site-analytics-chart" aria-label="Daily site traffic trend">
                    <ResponsiveContainer width="100%" height={280}>
                      <AreaChart data={trend} margin={{ top: 12, right: 12, left: -20, bottom: 0 }}>
                        <defs>
                          <linearGradient id="siteVisitsFill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor="var(--brand-orange)" stopOpacity={0.28} />
                            <stop offset="100%" stopColor="var(--brand-orange)" stopOpacity={0.02} />
                          </linearGradient>
                        </defs>
                        <CartesianGrid stroke="var(--line-soft)" strokeDasharray="3 3" vertical={false} />
                        <XAxis dataKey="date" tickFormatter={(value) => dateLabel(value, { month: 'short', day: 'numeric' })} tick={{ fill: 'var(--text-muted)', fontSize: 11 }} tickLine={false} axisLine={false} minTickGap={28} />
                        <YAxis allowDecimals={false} tick={{ fill: 'var(--text-muted)', fontSize: 11 }} tickLine={false} axisLine={false} width={34} />
                        <Tooltip content={<TrendTooltip />} cursor={{ stroke: 'var(--brand-orange)', strokeDasharray: '4 4' }} />
                        <Area type="monotone" dataKey="visits" name="Page views" stroke="var(--brand-orange)" strokeWidth={2.5} fill="url(#siteVisitsFill)" />
                        <Area type="monotone" dataKey="unique_visitors" name="Unique visitors" stroke="var(--brand-cyan)" strokeWidth={2} fill="none" />
                      </AreaChart>
                    </ResponsiveContainer>
                  </div>
                  <details className="site-analytics-data-summary">
                    <summary>View daily values</summary>
                    <div className="site-analytics-daily-grid">
                      {trend.map((item) => <span key={item.date}>{dateLabel(item.date)}: <strong>{number(item.visits)}</strong> / {number(item.unique_visitors)} unique</span>)}
                    </div>
                  </details>
                </>
              ) : <p className="empty">No visits recorded in this window yet.</p>}
            </section>

            <section className="panel site-analytics-list-panel">
              <div className="panel-heading">
                <div className="heading-with-icon">
                  <Globe2 className="panel-icon orange" aria-hidden="true" />
                  <div><h2>Top pages</h2><span>Where visitors spend attention</span></div>
                </div>
              </div>
              <BreakdownList items={analytics.top_pages || []} label="page" valueKey="path" />
            </section>
          </div>

          <div className="site-analytics-detail-grid">
            <section className="panel site-analytics-list-panel">
              <div className="panel-heading"><div className="heading-with-icon"><Globe2 className="panel-icon orange" aria-hidden="true" /><div><h2>Traffic sources</h2><span>UTM source or direct</span></div></div></div>
              <BreakdownList items={analytics.sources || []} label="source" valueKey="source" />
            </section>
            <section className="panel site-analytics-list-panel">
              <div className="panel-heading"><div className="heading-with-icon"><Monitor className="panel-icon orange" aria-hidden="true" /><div><h2>Device mix</h2><span>Reported by viewport class</span></div></div></div>
              <BreakdownList items={(analytics.devices || []).map((item) => ({ ...item, device_type: item.device_type === 'mobile' ? 'Mobile' : item.device_type === 'tablet' ? 'Tablet' : item.device_type === 'desktop' ? 'Desktop' : 'Unknown' }))} label="device" valueKey="device_type" />
              <div className="site-analytics-device-hint"><Smartphone size={14} aria-hidden="true" /> Mobile and tablet views are separated for layout decisions.</div>
            </section>
            <section className="panel site-analytics-list-panel">
              <div className="panel-heading"><div className="heading-with-icon"><Globe2 className="panel-icon orange" aria-hidden="true" /><div><h2>Referring sites</h2><span>Hostname only</span></div></div></div>
              <BreakdownList items={analytics.referrers || []} label="referrer" valueKey="referrer_host" />
            </section>
          </div>
        </>
      )}

      {/* TAB 2: FORM DROP-OFFS & INTERACTIONS */}
      {activeTab === 'forms' && (
        <section className="panel site-analytics-form-panel">
          <div className="panel-heading">
            <div className="heading-with-icon">
              <FileText className="panel-icon orange" aria-hidden="true" />
              <div>
                <h2>Form interaction & drop-off analysis</h2>
                <span>Identify field-level bottlenecks, completion rates, and abandonment points</span>
              </div>
            </div>
          </div>

          <div className="metric-grid" style={{ marginBottom: '20px' }}>
            <Metric icon={FileText} label="Form sessions" value={number(formSummary.total)} detail="Started forms" />
            <Metric icon={CheckCircle2} label="Completions" value={number(formSummary.submitted)} detail="Successfully submitted" />
            <Metric icon={TrendingDown} label="Abandonments" value={number(formSummary.abandoned)} detail="Exited before submitting" />
            <Metric icon={Percent} label="Drop-off Rate" value={`${formSummary.abandonment_rate || 0}%`} detail="Abandonment percentage" />
          </div>

          {formSummary.forms && formSummary.forms.length > 0 ? (
            <div className="report-table-wrapper">
              <table className="standard-table">
                <thead>
                  <tr>
                    <th>Form Name</th>
                    <th>Started</th>
                    <th>Submitted</th>
                    <th>Abandoned</th>
                    <th>Drop-off Rate</th>
                    <th>Avg. Time</th>
                    <th>Top Abandoned Fields</th>
                  </tr>
                </thead>
                <tbody>
                  {formSummary.forms.map((form) => (
                    <tr key={form.form_id}>
                      <td><strong>{form.form_name}</strong><br /><small className="text-muted">#{form.form_id}</small></td>
                      <td>{number(form.starts)}</td>
                      <td><span className="badge badge-success">{number(form.completions)}</span></td>
                      <td><span className="badge badge-warning">{number(form.abandonments)}</span></td>
                      <td>
                        <strong style={{ color: form.abandonment_rate > 50 ? '#ef4444' : 'inherit' }}>
                          {form.abandonment_rate}%
                        </strong>
                      </td>
                      <td>{formatDuration(form.avg_time_seconds)}</td>
                      <td>
                        {form.top_dropped_fields && Object.keys(form.top_dropped_fields).length > 0 ? (
                          <div style={{ display: 'flex', gap: '4px', flexWrap: 'wrap' }}>
                            {Object.entries(form.top_dropped_fields).map(([field, count]) => (
                              <span key={field} className="badge badge-subtle" style={{ fontSize: '11px' }}>
                                {field} ({count})
                              </span>
                            ))}
                          </div>
                        ) : <span className="text-muted">—</span>}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : (
            <p className="empty">No form interactions recorded in this timeframe. Visitors will be tracked automatically as they fill quote or contact forms.</p>
          )}
        </section>
      )}

      {/* TAB 3: SCROLL DEPTH & DURATION */}
      {activeTab === 'engagement' && (
        <div className="site-analytics-detail-grid" style={{ gridTemplateColumns: '1fr 1fr' }}>
          <section className="panel site-analytics-list-panel">
            <div className="panel-heading">
              <div className="heading-with-icon">
                <Percent className="panel-icon orange" aria-hidden="true" />
                <div><h2>Scroll depth distribution</h2><span>How far down pages visitors scroll</span></div>
              </div>
            </div>

            <div className="site-analytics-breakdown-list">
              {[
                { label: 'Top of page (0 – 25%)', key: '0_25', count: scrollQuartiles['0_25'] || 0 },
                { label: 'Mid-upper page (26 – 50%)', key: '26_50', count: scrollQuartiles['26_50'] || 0 },
                { label: 'Mid-lower page (51 – 75%)', key: '51_75', count: scrollQuartiles['51_75'] || 0 },
                { label: 'Full page reach (76 – 100%)', key: '76_100', count: scrollQuartiles['76_100'] || 0 },
              ].map((bucket) => {
                const pct = Math.round((bucket.count / totalScrollVisits) * 100)
                return (
                  <div className="site-analytics-breakdown-row" key={bucket.key}>
                    <div className="site-analytics-breakdown-copy">
                      <span>{bucket.label}</span>
                      <strong>{number(bucket.count)} visits ({pct}%)</strong>
                    </div>
                    <div className="site-analytics-breakdown-track" aria-hidden="true">
                      <span style={{ width: `${Math.max(6, pct)}%` }} />
                    </div>
                  </div>
                )
              })}
            </div>
          </section>

          <section className="panel site-analytics-list-panel">
            <div className="panel-heading">
              <div className="heading-with-icon">
                <Clock className="panel-icon orange" aria-hidden="true" />
                <div><h2>Page engagement duration</h2><span>Time spent actively reading</span></div>
              </div>
            </div>

            <div className="site-analytics-breakdown-list">
              {(analytics.top_pages || []).map((page) => (
                <div className="site-analytics-breakdown-row" key={page.path}>
                  <div className="site-analytics-breakdown-copy">
                    <span>{pageLabel(page.path)}</span>
                    <strong>{formatDuration(page.avg_duration)}</strong>
                  </div>
                  <small className="text-muted" style={{ fontSize: '11px' }}>
                    Avg. Scroll Depth: {page.avg_scroll}% &bull; {number(page.visits)} views
                  </small>
                </div>
              ))}
            </div>
          </section>
        </div>
      )}

      {/* TAB 4: WEB PUSH NOTIFICATIONS */}
      {activeTab === 'push' && (
        <div className="site-analytics-detail-grid" style={{ gridTemplateColumns: '1.2fr 1fr' }}>
          <section className="panel">
            <div className="panel-heading">
              <div className="heading-with-icon">
                <Bell className="panel-icon orange" aria-hidden="true" />
                <div>
                  <h2>Web Push Notification Broadcast</h2>
                  <span>Send instant browser alerts to subscribed visitors even when they are offline</span>
                </div>
              </div>
            </div>

            <form onSubmit={handleSendPush} className="modal-form" style={{ display: 'grid', gap: '12px' }}>
              <div>
                <label>Notification Title</label>
                <input 
                  type="text" 
                  required 
                  maxLength={191}
                  placeholder="e.g. Weekend Flash Sale: 20% Off Hand Fans!"
                  value={pushForm.title}
                  onChange={(e) => setPushForm({ ...pushForm, title: e.target.value })}
                />
              </div>

              <div>
                <label>Message Body</label>
                <textarea 
                  required 
                  rows={3}
                  maxLength={1000}
                  placeholder="e.g. Order custom branded hand fans with free delivery this Saturday..."
                  value={pushForm.body}
                  onChange={(e) => setPushForm({ ...pushForm, body: e.target.value })}
                />
              </div>

              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '10px' }}>
                <div>
                  <label>Destination Link (URL)</label>
                  <input 
                    type="text" 
                    placeholder="/hand-fans.html or https://dutrun.com.ng"
                    value={pushForm.url}
                    onChange={(e) => setPushForm({ ...pushForm, url: e.target.value })}
                  />
                </div>

                <div>
                  <label>Audience Target</label>
                  <select 
                    value={pushForm.target}
                    onChange={(e) => setPushForm({ ...pushForm, target: e.target.value })}
                  >
                    <option value="all">All Active Subscribers</option>
                    <option value="mobile">Mobile Devices Only</option>
                    <option value="desktop">Desktop Browsers Only</option>
                  </select>
                </div>
              </div>

              <button 
                type="submit" 
                className="primary-action" 
                disabled={pushSending || !pushForm.title || !pushForm.body}
                style={{ marginTop: '8px', display: 'inline-flex', alignItems: 'center', gap: '8px', justifySelf: 'start' }}
              >
                <Send size={15} />
                <span>{pushSending ? 'Dispatching Broadcast…' : 'Send Push Broadcast'}</span>
              </button>
            </form>
          </section>

          <section className="panel">
            <div className="panel-heading">
              <div className="heading-with-icon">
                <Users className="panel-icon orange" aria-hidden="true" />
                <div><h2>Subscribers & Past Broadcasts</h2><span>Audience breakdown</span></div>
              </div>
            </div>

            <div className="metric-grid" style={{ gridTemplateColumns: 'repeat(3, 1fr)', marginBottom: '16px' }}>
              <Metric icon={Users} label="Total" value={number(pushSubscribers?.total_subscribers || summary.active_subscribers || 0)} detail="Active tokens" />
              <Metric icon={Smartphone} label="Mobile" value={number(pushSubscribers?.devices?.mobile || 0)} detail="Smartphones" />
              <Metric icon={Monitor} label="Desktop" value={number(pushSubscribers?.devices?.desktop || 0)} detail="Computers" />
            </div>

            <h4>Recent Broadcast History</h4>
            {pushSubscribers?.recent_broadcasts && pushSubscribers.recent_broadcasts.length > 0 ? (
              <div className="site-analytics-breakdown-list">
                {pushSubscribers.recent_broadcasts.map((item) => (
                  <div className="site-analytics-breakdown-row" key={item.id}>
                    <div className="site-analytics-breakdown-copy">
                      <span><strong>{item.title}</strong></span>
                      <small className="badge badge-subtle">{item.sent_count} sent</small>
                    </div>
                    <small className="text-muted" style={{ fontSize: '11px', display: 'block', marginTop: '2px' }}>
                      {item.body} &bull; {dateLabel(item.created_at ? item.created_at.substring(0, 10) : '')}
                    </small>
                  </div>
                ))}
              </div>
            ) : (
              <p className="empty">No broadcasts have been sent yet.</p>
            )}
          </section>
        </div>
      )}
    </div>
  )
}
