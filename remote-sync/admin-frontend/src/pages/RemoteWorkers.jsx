import { useState } from 'react'
import { Clipboard, KeyRound, Mail, MoveHorizontal, Pencil, Plus, Trash2, UserRoundCheck, UsersRound, X } from 'lucide-react'

const blankWorker = { id: null, name: '', breedj_number: '', email: '', position: '', is_active: true }

function parseApiDate(value) {
  if (!value) return null
  const direct = new Date(value)
  if (!Number.isNaN(direct.getTime())) return direct

  const normalized = String(value).replace(' ', 'T')
  const utcValue = /(?:Z|[+-]\d{2}:\d{2})$/i.test(normalized) ? normalized : `${normalized}Z`
  const parsed = new Date(utcValue)

  return Number.isNaN(parsed.getTime()) ? null : parsed
}

function formatClockTime(value, timezone) {
  const date = parseApiDate(value)
  if (!date) return '—'
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone: timezone }).format(date)
}

function formatWorkDate(value, timezone) {
  if (!value) return '—'
  const date = new Date(`${String(value).slice(0, 10)}T12:00:00Z`)
  if (Number.isNaN(date.getTime())) return '—'
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: timezone }).format(date)
}

function statusLabel(worker) {
  return { clocked_in: 'Clocked in', awaiting_clock_in: 'Awaiting clock-in', pending: 'Code pending', expired: 'Window closed', not_generated: 'Code not generated', inactive: 'Inactive' }[worker.clock_in_status] || 'Unavailable'
}

export default function RemoteWorkersSection({ workers, meta, onSave, onDeactivate, onViewCode, onHistory, isBusy }) {
  const [form, setForm] = useState(blankWorker)
  const [showForm, setShowForm] = useState(false)
  const [selectedWorker, setSelectedWorker] = useState(null)
  const [history, setHistory] = useState([])
  const [historyFilters, setHistoryFilters] = useState({ from: '', to: '' })
  const [historyLoading, setHistoryLoading] = useState(false)
  const [historyError, setHistoryError] = useState('')
  const [generatedCode, setGeneratedCode] = useState(null)
  const [copiedCode, setCopiedCode] = useState(false)

  const busy = isBusy('remote-worker-form')
  const activeWorkers = workers.filter((worker) => worker.is_active)
  const clockedIn = workers.filter((worker) => worker.clock_in_status === 'clocked_in')
  const openCreate = () => { setForm(blankWorker); setShowForm(true) }
  const closeForm = () => { if (!busy) { setShowForm(false); setForm(blankWorker) } }
  const edit = (worker) => {
    setForm({ id: worker.id, name: worker.name || '', breedj_number: worker.breedj_number || '', email: worker.email || '', position: worker.position || '', is_active: Boolean(worker.is_active) })
    setShowForm(true)
  }
  const submit = async (event) => {
    const result = await onSave(event, form)
    if (result?.ok) {
      setShowForm(false)
      setForm(blankWorker)
    }
  }
  const loadHistory = async (worker, filters = historyFilters) => {
    setHistoryLoading(true)
    setHistoryError('')
    try {
      const data = await onHistory(worker, filters)
      setHistory(data.data || [])
    } catch (error) {
      setHistory([])
      setHistoryError(error.message || 'Unable to load this worker’s clock-in history.')
    } finally {
      setHistoryLoading(false)
    }
  }
  const selectWorker = async (worker) => {
    setSelectedWorker(worker)
    const filters = { from: '', to: '' }
    setHistoryFilters(filters)
    await loadHistory(worker, filters)
  }
  const filterHistory = async (event) => {
    event.preventDefault()
    if (selectedWorker) await loadHistory(selectedWorker)
  }
  const viewCode = async (worker) => {
    const result = await onViewCode(worker)
    if (result?.ok && result.data?.data?.clock_in_code) {
      setCopiedCode(false)
      setGeneratedCode({ worker, ...result.data.data })
    }
  }
  const copyGeneratedCode = async () => {
    try {
      await navigator.clipboard.writeText(generatedCode.clock_in_code)
      setCopiedCode(true)
    } catch {
      setCopiedCode(false)
    }
  }
  const closeGeneratedCode = () => {
    setGeneratedCode(null)
    setCopiedCode(false)
  }

  return (
    <section className="remote-workers-page">
      <div className="remote-workers-hero panel">
        <div><span className="eyebrow">Remote attendance</span><h2>Remote workers</h2><p>Manage remote team details and review the daily clock-in record. Codes are emailed at 12:00 PM and expire at 3:00 PM ({meta.timezone || 'Africa/Lagos'}).</p></div>
        <button className="primary-action remote-workers-add" type="button" onClick={openCreate}><Plus size={17} /> Add remote worker</button>
      </div>

      <div className="remote-worker-summary-grid" aria-label="Remote attendance summary">
        <article className="remote-summary-card"><UsersRound size={18} aria-hidden="true" /><span>Active workers</span><strong>{activeWorkers.length}</strong></article>
        <article className="remote-summary-card"><UserRoundCheck size={18} aria-hidden="true" /><span>Clocked in</span><strong>{clockedIn.length}</strong></article>
        <article className="remote-summary-card"><Mail size={18} aria-hidden="true" /><span>Clock-in date</span><strong>{meta.work_date || 'Today'}</strong></article>
      </div>

      <section className="panel remote-worker-table-panel" aria-labelledby="remote-worker-register-title">
        <div className="panel-heading"><div><h3 id="remote-worker-register-title">Daily attendance register</h3><p>Clock-in times are shown in {meta.timezone || 'Africa/Lagos'}.</p></div></div>
        {workers.length ? <p className="remote-table-scroll-hint" aria-hidden="true"><MoveHorizontal size={15} /> Swipe to view all attendance columns</p> : null}
        {workers.length ? <div className="table-wrap"><table className="remote-worker-table">
          <thead><tr><th scope="col">Associate</th><th scope="col">BREEDJ no.</th><th scope="col">Position</th><th scope="col">Clock-in time</th><th scope="col">Status</th><th scope="col"><span className="sr-only">Actions</span></th></tr></thead>
          <tbody>{workers.map((worker) => <tr key={worker.id}>
            <td><strong className="remote-worker-history-trigger" role="button" tabIndex={0} onClick={() => selectWorker(worker)} onKeyDown={(event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); selectWorker(worker) } }} aria-label={`View ${worker.name} clock-in history`}>{worker.name}</strong><span>{worker.email}</span></td><td className="remote-worker-code">{worker.breedj_number}</td><td>{worker.position}</td><td className="tabular">{formatClockTime(worker.clocked_in_at, meta.timezone)}</td><td><span className={`remote-status remote-status-${worker.clock_in_status}`}>{statusLabel(worker)}</span></td>
            <td className="remote-worker-actions">{worker.is_active ? <button className="remote-worker-generate-code" type="button" disabled={isBusy(`remote-worker-code-${worker.id}`)} onClick={() => viewCode(worker)} aria-label={`View the active clock-in code for ${worker.name}`}><KeyRound size={16} />View code</button> : null}<button className="icon-action" type="button" onClick={() => edit(worker)} aria-label={`Edit ${worker.name}`}><Pencil size={16} /></button>{worker.is_active ? <button className="icon-action danger" type="button" disabled={isBusy(`remote-worker-deactivate-${worker.id}`)} onClick={() => onDeactivate(worker)} aria-label={`Deactivate ${worker.name}`}><Trash2 size={16} /></button> : null}</td>
          </tr>)}</tbody>
        </table></div> : <p className="empty remote-worker-empty">No remote workers have been added yet.</p>}
      </section>

      {generatedCode ? <div className="remote-worker-modal-backdrop" role="presentation" onMouseDown={closeGeneratedCode}>
        <section className="remote-worker-code-modal panel" aria-modal="true" role="dialog" aria-labelledby="remote-worker-code-title" onMouseDown={(event) => event.stopPropagation()}>
          <div className="panel-heading"><div><span className="eyebrow">Manual fallback</span><h3 id="remote-worker-code-title">Clock-in code</h3><p>Share this privately with {generatedCode.worker.name}. It expires at {formatClockTime(generatedCode.expires_at, meta.timezone)}.</p></div><button className="icon-action" type="button" onClick={closeGeneratedCode} aria-label="Close clock-in code"><X size={16} /></button></div>
          <output className="remote-worker-generated-code" aria-label={`Clock-in code for ${generatedCode.worker.name}`}>{generatedCode.clock_in_code}</output>
          <p className="remote-worker-code-note">This is the existing daily code. It is retrieved from encrypted storage and is not included in the audit log.</p>
          <div className="form-actions"><button className="ghost" type="button" onClick={closeGeneratedCode}>Close</button><button className="primary-action" type="button" onClick={copyGeneratedCode}><Clipboard size={16} />{copiedCode ? 'Copied' : 'Copy code'}</button></div>
        </section>
      </div> : null}

      {selectedWorker ? <div className="remote-worker-modal-backdrop" role="presentation" onMouseDown={() => setSelectedWorker(null)}><section className="panel remote-worker-history-panel remote-worker-history-modal" role="dialog" aria-modal="true" aria-labelledby="remote-worker-history-title" onMouseDown={(event) => event.stopPropagation()}>
        <div className="panel-heading">
          <div><span className="eyebrow">Attendance history</span><h3 id="remote-worker-history-title">{selectedWorker.name}</h3><p>Review daily clock-in times in {meta.timezone || 'Africa/Lagos'}.</p></div>
          <button className="icon-action" type="button" onClick={() => setSelectedWorker(null)} aria-label={`Close ${selectedWorker.name} clock-in history`}><X size={16} /></button>
        </div>
        <form className="remote-history-filter" onSubmit={filterHistory}>
          <label className="field"><span>From</span><input type="date" value={historyFilters.from} onChange={(event) => setHistoryFilters({ ...historyFilters, from: event.target.value })} /></label>
          <label className="field"><span>To</span><input type="date" value={historyFilters.to} onChange={(event) => setHistoryFilters({ ...historyFilters, to: event.target.value })} /></label>
          <button className="primary-action" type="submit" disabled={historyLoading}>{historyLoading ? 'Loading…' : 'Apply filter'}</button>
          <button type="button" disabled={historyLoading} onClick={() => { const filters = { from: '', to: '' }; setHistoryFilters(filters); loadHistory(selectedWorker, filters) }}>Clear</button>
        </form>
        {historyError ? <p className="remote-history-message" role="alert">{historyError}</p> : null}
        {!historyError && !historyLoading ? <div className="table-wrap"><table className="remote-history-table"><thead><tr><th scope="col">Date</th><th scope="col">Clock-in time</th><th scope="col">Code window</th></tr></thead><tbody>{history.map((clockIn) => <tr key={clockIn.id}><td>{formatWorkDate(clockIn.work_date, meta.timezone)}</td><td className="tabular">{formatClockTime(clockIn.clocked_in_at, meta.timezone)}</td><td>{formatClockTime(clockIn.code_generated_at, meta.timezone)} – {formatClockTime(clockIn.expires_at, meta.timezone)}</td></tr>)}</tbody></table></div> : null}
        {!historyError && !historyLoading && !history.length ? <p className="empty remote-worker-empty">No clock-in records match this date range.</p> : null}
      </section></div> : null}

      {showForm ? <div className="remote-worker-modal-backdrop" role="presentation" onMouseDown={closeForm}>
        <form className="remote-worker-modal panel" aria-modal="true" role="dialog" aria-labelledby="remote-worker-form-title" onMouseDown={(event) => event.stopPropagation()} onSubmit={submit}>
          <div className="panel-heading"><div><span className="eyebrow">Remote worker</span><h3 id="remote-worker-form-title">{form.id ? 'Edit remote worker' : 'Add remote worker'}</h3></div></div>
          <div className="remote-worker-form-grid">
            <label className="field"><span>Associate name</span><input required value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} /></label><label className="field"><span>BREEDJ number</span><input required value={form.breedj_number} onChange={(event) => setForm({ ...form, breedj_number: event.target.value.toUpperCase() })} /></label>
            <label className="field"><span>Email address</span><input required type="email" value={form.email} onChange={(event) => setForm({ ...form, email: event.target.value })} /></label><label className="field"><span>Position</span><input required value={form.position} onChange={(event) => setForm({ ...form, position: event.target.value })} /></label>
            {form.id ? <label className="check-label remote-worker-active"><input type="checkbox" checked={form.is_active} onChange={(event) => setForm({ ...form, is_active: event.target.checked })} /><span>Worker is active</span></label> : null}
          </div>
          <div className="form-actions"><button className="ghost" type="button" onClick={closeForm}>Cancel</button><button className="primary-action" disabled={busy} type="submit">{busy ? 'Saving…' : form.id ? 'Save changes' : 'Add worker'}</button></div>
        </form>
      </div> : null}
    </section>
  )
}
