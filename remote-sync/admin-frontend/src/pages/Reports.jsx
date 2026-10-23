import React, { useState } from 'react'
import { 
  FileText, 
  Settings, 
  Activity, 
  Layers, 
  Download, 
  Calendar, 
  Cpu, 
  Wrench,
  ChevronRight,
  User,
  Plus,
  Edit
} from 'lucide-react'
import { 
  currency, 
  formatDate, 
  navLabel,
  machineToForm
} from '../utils/helpers.js'
import { 
  reportOptions, 
  emptyMachine 
} from '../utils/constants.js'
import Notice from '../components/Notice.jsx'
import { SearchableSelect } from '../components/ui/searchable-select.jsx'
import useDelayedModalClose from '../hooks/useDelayedModalClose.js'

function Metric({ label, value }) {
  return (
    <div className="metric">
      <span>{label}</span>
      <strong>{value}</strong>
    </div>
  )
}

function Status({ status }) {
  return (
    <span className={`status-pill status-${status || 'available'}`}>
      {navLabel(status)}
    </span>
  )
}

export default function ReportSection({ 
  report, 
  setReport, 
  onLoad, 
  onExport, 
  isBusy,
  machines = [],
  departments = [],
  machineForm,
  setMachineForm,
  onMachineSubmit,
  machineBusy,
  auditLogs = [],
  message
}) {
  const [activeModal, setActiveModal] = useState(null)
  const closeModal = useDelayedModalClose(() => setActiveModal(null))

  async function loadReportAndClose(event) {
    const result = await onLoad(event)
    if (result !== false) closeModal()
    return result
  }

  async function submitMachine(event) {
    const result = await onMachineSubmit(event)
    if (result !== false) closeModal()
    return result
  }

  function openMachineModal(mach = null) {
    setMachineForm(mach ? machineToForm(mach) : emptyMachine)
    setActiveModal('machine')
  }

  return (
    <div className="tab-pane-stack animated-fade-in">
      
      {/* Reports Section */}
      <section id="reports" className="panel">
        <div className="panel-heading">
          <div className="heading-with-icon">
            <FileText className="panel-icon orange" />
            <div>
              <h2>Management Reports & Export</h2>
              <span>{report.data?.data?.length || 0} rows retrieved</span>
            </div>
          </div>
          <button 
            type="button" 
            className="primary-action"
            onClick={() => setActiveModal('report')}
          >
            <Calendar size={14} /> Set Date Range & Report
          </button>
        </div>

        {report.data ? (
          <div className="report-workspace-wrapper">
            <div className="report-grid">
              {Object.entries(report.data.summary || {}).map(([key, value]) => (
                <Metric 
                  key={key} 
                  label={navLabel(key)} 
                  value={typeof value === 'number' && key.includes('total') ? currency(value) : value} 
                />
              ))}
            </div>
            
            <div className="report-table-wrapper">
              <div className="report-table">
                {(report.data.data || []).slice(0, 25).map((row, index) => (
                  <article className="compact-row" key={index}>
                    {Object.entries(row).slice(0, 8).map(([key, value]) => (
                      <div key={key}>
                        <strong>{navLabel(key)}</strong>
                        <span>{String(value ?? '')}</span>
                      </div>
                    ))}
                  </article>
                ))}
              </div>
            </div>
          </div>
        ) : (
          <span className="empty">No report loaded. Use controls to configure dates and fetch operational metrics.</span>
        )}
      </section>


      {/* OVERLAY DIALOGS */}

      {activeModal === 'report' && (
        <div className="hub-modal-backdrop" role="presentation" onMouseDown={() => setActiveModal(null)}>
          <section className="hub-modal" role="dialog" aria-modal="true" onMouseDown={(e) => e.stopPropagation()}>
            <button className="hub-modal-close" onClick={() => setActiveModal(null)}>×</button>
            <div className="hub-modal-head">
              <span className="eyebrow">Reports desk</span>
              <h2>Configure report settings</h2>
            </div>
            <form onSubmit={loadReportAndClose} className="hub-modal-body modal-form">
              <Notice message={message} />
              <div className="field-grid">
                <label className="field">
                  <span>Report Type</span>
                  <SearchableSelect value={report.slug} onChange={(e) => setReport({ ...report, slug: e.target.value, data: null })}>
                    {reportOptions.map(([val, lbl]) => <option key={val} value={val}>{lbl}</option>)}
                  </SearchableSelect>
                </label>
                <label className="field">
                  <span>Start Date</span>
                  <input type="date" value={report.from} onChange={(e) => setReport({ ...report, from: e.target.value })} />
                </label>
                <label className="field">
                  <span>End Date</span>
                  <input type="date" value={report.to} onChange={(e) => setReport({ ...report, to: e.target.value })} />
                </label>
              </div>
              <div className="actions form-actions report-actions-row">
                <button className="primary-action" type="submit" disabled={isBusy('report-load')}>
                  {isBusy('report-load') ? 'Loading…' : 'Load Report'}
                </button>
                <button type="button" disabled={!report.data || isBusy('report-export-csv')} onClick={() => onExport('csv')}>
                  {isBusy('report-export-csv') ? 'Exporting…' : <><Download size={13} /> CSV</>}
                </button>
                <button type="button" disabled={!report.data || isBusy('report-export-pdf')} onClick={() => onExport('pdf')}>
                  <FileText size={13} /> PDF
                </button>
                <button type="button" disabled={!report.data || isBusy('report-export-xlsx')} onClick={() => onExport('xlsx')}>
                  Excel
                </button>
              </div>
            </form>
          </section>
        </div>
      )}

    </div>
  )
}
