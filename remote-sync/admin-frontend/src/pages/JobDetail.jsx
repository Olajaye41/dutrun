import React, { useState, useEffect, useMemo, useRef } from 'react'
import { createPortal } from 'react-dom'
import { 
  X, 
  Copy, 
  Check, 
  Calendar, 
  AlertTriangle, 
  FileText, 
  MessageSquare, 
  UserCheck, 
  Cpu, 
  Boxes, 
  Truck, 
  ThumbsUp, 
  History,
  Plus,
  Upload,
  UserPlus
} from 'lucide-react'
import { 
  jobDeadlineLabel, 
  jobStageForStatus, 
  getJobBlockers, 
  currency, 
  formatDate, 
  navLabel, 
  canUploadArtwork, 
  roleList 
} from '../utils/helpers.js'
import useDelayedModalClose from '../hooks/useDelayedModalClose.js'

function StatusBadge({ status }) {
  return (
    <span className={`status-pill status-${status}`}>
      {navLabel(status)}
    </span>
  )
}

export default function JobDetail({ 
  job, 
  role, 
  departments = [], 
  staff = [], 
  machines = [], 
  materials = [], 
  api, 
  isMobile, 
  onCopyJobNumber, 
  onRefresh, 
  onOpenFile, 
  onClose 
}) {
  const [activeTab, setActiveTab] = useState('summary')
  const [messageForm, setMessageForm] = useState('')
  const [assignmentForm, setAssignmentForm] = useState({ department_id: '', user_id: '', role_on_job: '' })
  const [deliveryForm, setDeliveryForm] = useState({ delivery_method: '', recipient_name: '', recipient_phone: '', delivery_address: '', proof_file_id: '', notes: '' })
  const [fileForm, setFileForm] = useState({ file_type: canUploadArtwork(role) ? 'artwork' : 'proof', notes: '', files: [] })
  const [productionForm, setProductionForm] = useState({ machine_id: '', operator_id: '', quantity_planned: '', queue_position: '' })
  const [usageForm, setUsageForm] = useState({ material_stock_id: '', material_name: '', quantity: '', unit: '', unit_cost: '' })
  const [detailNotice, setDetailNotice] = useState(null)
  const [pendingDetailAction, setPendingDetailAction] = useState('')
  const [activeModal, setActiveModal] = useState(null)
  const [copied, setCopied] = useState(false)
  const modalRoot = typeof document !== 'undefined' ? document.body : null
  const apiRef = useRef(api)
  const detailNoticeTimerRef = useRef(null)
  const closeModal = useDelayedModalClose(() => setActiveModal(null))

  useEffect(() => {
    apiRef.current = api
  }, [api])

  useEffect(() => () => {
    if (detailNoticeTimerRef.current) {
      clearTimeout(detailNoticeTimerRef.current)
    }
  }, [])

  const handleCopy = () => {
    onCopyJobNumber?.(job.job_no)
    setCopied(true)
    setTimeout(() => setCopied(false), 2000)
  }

  async function runDetailTask(key, task, successMessage) {
    if (pendingDetailAction) return false
    setPendingDetailAction(key)
    setDetailNotice(null)
    if (detailNoticeTimerRef.current) {
      clearTimeout(detailNoticeTimerRef.current)
      detailNoticeTimerRef.current = null
    }
    try {
      await task()
      setDetailNotice({ text: successMessage, tone: 'success' })
      detailNoticeTimerRef.current = window.setTimeout(() => {
        setDetailNotice(null)
        detailNoticeTimerRef.current = null
      }, 4000)
      closeModal()
      onRefresh?.()
      return true
    } catch (error) {
      setDetailNotice({ text: error.message || 'Handoff action failed. Please try again.', tone: 'error' })
      return false
    } finally {
      setPendingDetailAction('')
    }
  }

  // Permission guards
  const roles = roleList(role)
  const isOM = roles.includes('operations_manager') || roles.includes('superadmin')
  const isPrint = roles.includes('print_operator')
  const isBranding = roles.includes('branding_staff')
  const isDelivery = roles.includes('delivery_staff')
  
  const canAssign = isOM
  const canProduce = isPrint || isOM
  const canDeliver = isDelivery || isOM
  const canReview = isOM

  const files = job.files || []
  const assignments = job.assignments || []
  const productionRuns = job.production_runs || job.productionRuns || []
  const deliveryRecords = job.deliveries || []

  const assignmentStaff = useMemo(() => {
    if (!assignmentForm.department_id) return staff
    const deptId = Number(assignmentForm.department_id)
    return staff.filter((member) => Number(member.department_id || member.department?.id) === deptId)
  }, [assignmentForm.department_id, staff])

  // Modals Save Handlers
  async function uploadFile(event) {
    event.preventDefault()
    if (!fileForm.files.length) return
    return runDetailTask('file', async () => {
      const formData = new FormData()
      formData.append('file_type', fileForm.file_type)
      formData.append('notes', fileForm.notes)
      fileForm.files.forEach((file) => formData.append('files[]', file))
      await apiRef.current(`/jobs/${job.id}/files`, {
        method: 'POST',
        body: formData
      })
      setFileForm({ file_type: canUploadArtwork(role) ? 'artwork' : 'proof', notes: '', files: [] })
    }, 'Files uploaded successfully.')
  }

  async function submitMessage(event) {
    event.preventDefault()
    if (!messageForm.trim()) return
    return runDetailTask('message', async () => {
      await apiRef.current(`/jobs/${job.id}/messages`, {
        method: 'POST',
        body: JSON.stringify({ message: messageForm })
      })
      setMessageForm('')
    }, 'Message logged.')
  }

  async function submitAssignment(event) {
    event.preventDefault()
    return runDetailTask('assignment', async () => {
      await apiRef.current(`/jobs/${job.id}/assign`, {
        method: 'POST',
        body: JSON.stringify({
          department_id: Number(assignmentForm.department_id),
          user_id: assignmentForm.user_id ? Number(assignmentForm.user_id) : null,
          role_on_job: assignmentForm.role_on_job
        })
      })
      setAssignmentForm({ department_id: '', user_id: '', role_on_job: '' })
    }, 'Job assigned.')
  }

  async function submitProductionRun(event) {
    event.preventDefault()
    return runDetailTask('production', async () => {
      await apiRef.current('/production-runs', {
        method: 'POST',
        body: JSON.stringify({
          job_ticket_id: job.id,
          machine_id: Number(productionForm.machine_id),
          operator_id: productionForm.operator_id ? Number(productionForm.operator_id) : null,
          quantity_planned: Number(productionForm.quantity_planned),
          queue_position: productionForm.queue_position ? Number(productionForm.queue_position) : null
        })
      })
      setProductionForm({ machine_id: '', operator_id: '', quantity_planned: '', queue_position: '' })
    }, 'Production run queued.')
  }

  async function submitMaterialUsage(event) {
    event.preventDefault()
    return runDetailTask('material', async () => {
      let materialStockId = usageForm.material_stock_id ? Number(usageForm.material_stock_id) : null
      let materialName = usageForm.material_name
      if (materialStockId) {
        const matching = materials.find(m => m.id === materialStockId)
        if (matching && !materialName) materialName = matching.name
      }
      await apiRef.current('/material-usages', {
        method: 'POST',
        body: JSON.stringify({
          job_ticket_id: job.id,
          material_stock_id: materialStockId,
          material_name: materialName,
          quantity: Number(usageForm.quantity),
          unit: usageForm.unit || 'unit',
          unit_cost: usageForm.unit_cost ? Number(usageForm.unit_cost) : null
        })
      })
      setUsageForm({ material_stock_id: '', material_name: '', quantity: '', unit: '', unit_cost: '' })
    }, 'Material usage recorded.')
  }

  async function submitDelivery(event, action) {
    event.preventDefault()
    return runDetailTask(action, async () => {
      const path = action === 'dispatch' ? `/jobs/${job.id}/dispatch` : `/jobs/${job.id}/deliver`
      await apiRef.current(path, {
        method: 'POST',
        body: JSON.stringify({
          delivery_method: deliveryForm.delivery_method,
          recipient_name: deliveryForm.recipient_name,
          recipient_phone: deliveryForm.recipient_phone,
          delivery_address: deliveryForm.delivery_address,
          proof_file_id: deliveryForm.proof_file_id ? Number(deliveryForm.proof_file_id) : null,
          notes: deliveryForm.notes
        })
      })
    }, action === 'dispatch' ? 'Job dispatched out for delivery.' : 'Job confirmed delivered.')
  }

  async function reviewFeedback(feedback, status) {
    return runDetailTask(`feedback-${feedback.id}`, async () => {
      await apiRef.current(`/jobs/${job.id}/feedback/${feedback.id}`, {
        method: 'PATCH',
        body: JSON.stringify({ resolution_status: status })
      })
    }, `Feedback resolved as ${status}.`)
  }

  const blockers = getJobBlockers(job)

  return (
    <section id="job-detail" className="panel detail-panel job-detail-screen animated-fade-in">
      <div className="job-detail-hero">
        <div className="job-detail-title">
          <span className="eyebrow">Job command center</span>
          <div className="job-detail-title-row">
            <h2>{job.job_no} — {job.title}</h2>
            <button
              className="copy-icon-button"
              type="button"
              aria-label={`Copy job number ${job.job_no}`}
              title="Copy job number"
              onClick={handleCopy}
            >
              {copied ? <Check size={14} className="green" /> : <Copy size={14} />}
            </button>
          </div>
          <p>{job.customer?.name || 'No customer linked'} · {job.job_type || 'Printing'}</p>
        </div>
        <div className="job-detail-actions">
          <StatusBadge status={job.overall_status} />
          <button className="ghost close-detail-btn" type="button" onClick={onClose}>
            <X size={15} /> Close Details
          </button>
        </div>
      </div>

      <Notice message={!activeModal ? detailNotice : null} />

      {/* Modern Tabs Bar */}
      <nav className="job-detail-tabs" aria-label="Job detail tabs">
        <button 
          className={activeTab === 'summary' ? 'active' : ''} 
          onClick={() => setActiveTab('summary')}
        >
          <FileText size={16} /> Summary
        </button>
        <button 
          className={activeTab === 'timeline' ? 'active' : ''} 
          onClick={() => setActiveTab('timeline')}
        >
          <History size={16} /> Timeline & Audit
        </button>
        <button 
          className={activeTab === 'files' ? 'active' : ''} 
          onClick={() => setActiveTab('files')}
        >
          <MessageSquare size={16} /> Files & Messages
        </button>
        <button 
          className={activeTab === 'production' ? 'active' : ''} 
          onClick={() => setActiveTab('production')}
        >
          <Cpu size={16} /> Production & Materials
        </button>
        <button 
          className={activeTab === 'delivery' ? 'active' : ''} 
          onClick={() => setActiveTab('delivery')}
        >
          <Truck size={16} /> Delivery & Feedback
        </button>
      </nav>

      {/* Tab Panels */}
      <div className="job-detail-tab-content">
        
        {/* SUMMARY TAB */}
        {activeTab === 'summary' && (
          <div className="tab-pane-grid animated-fade-in">
            <div className="job-detail-summary-strip">
              <div><span>Deadline</span><strong>{jobDeadlineLabel(job)}</strong></div>
              <div><span>Priority</span><strong>{navLabel(job.priority || 'normal')}</strong></div>
              <div>
                <span>Payment</span>
                <div className="payment-info-row">
                  <strong className={`payment-pill payment-${job.payment_status || 'unpaid'}`}>
                    {navLabel(job.payment_status || 'unpaid')}
                  </strong>
                </div>
              </div>
              <div>
                <span>Linked Invoice</span>
                <strong>{job.invoice?.invoice_no || 'Not linked'}</strong>
              </div>
              <div><span>Attachments</span><strong>{files.length}</strong></div>
            </div>

            {/* Readiness Blockers Panel */}
            <div className={`job-blockers ${blockers.length ? 'has-blockers' : 'clear'}`}>
              <div className="blocker-header">
                <AlertTriangle size={18} />
                <h3>{blockers.length ? 'Work needs attention' : 'Ready for production'}</h3>
              </div>
              {blockers.length ? (
                <ul>{blockers.map((b) => <li key={b}>{b}</li>)}</ul>
              ) : (
                <p>No active blockers (payment, assignment, or deadline) are currently detected.</p>
              )}
            </div>

            {/* Spec details card */}
            <div className="spec-card">
              <div className="spec-card-header">
                <h3>Job Brief & Description</h3>
              </div>
              <p className="spec-description">{job.description || 'No description notes recorded for this job ticket.'}</p>
              {job.items?.length ? (
                <div className="spec-items-table">
                  <div className="spec-table-header">
                    <span>Description</span>
                    <span>Quantity</span>
                    <span>Unit Cost</span>
                  </div>
                  {job.items.map((item, index) => (
                    <div className="spec-table-row" key={index}>
                      <span>{item.description}</span>
                      <span>{item.quantity} {item.unit}</span>
                      <span>{currency(item.unit_price)}</span>
                    </div>
                  ))}
                </div>
              ) : null}
            </div>
          </div>
        )}

        {/* TIMELINE TAB */}
        {activeTab === 'timeline' && (
          <div className="tab-pane-stack animated-fade-in">
            <div className="timeline-section">
              <h3>Workflow Stage History</h3>
              <div className="compact-list timeline-history-list">
                {(job.stage_logs || job.stageLogs || []).map((log) => (
                  <div className="compact-row" key={log.id}>
                    <div className="timeline-node">
                      <strong>Moved to {navLabel(log.to_status)}</strong>
                      <span>From {navLabel(log.from_status || 'start')}{log.notes ? ` · "${log.notes}"` : ''}</span>
                    </div>
                    <span>{formatDate(log.created_at)}</span>
                  </div>
                ))}
                {!(job.stage_logs || job.stageLogs || []).length && (
                  <span className="empty">No workflow history logs have been recorded yet.</span>
                )}
              </div>
            </div>

            <div className="governance-section">
              <h3>Governance Audit Trail</h3>
              <div className="compact-list governance-list">
                {(job.audit_logs || job.auditLogs || []).slice(0, 10).map((log) => (
                  <div className="compact-row" key={log.id}>
                    <div>
                      <strong>{navLabel(log.action)}</strong>
                      <span>{log.summary || log.user?.name || 'System action'}</span>
                    </div>
                    <span>{formatDate(log.created_at)}</span>
                  </div>
                ))}
              </div>
            </div>
          </div>
        )}

        {/* FILES & MESSAGES TAB */}
        {activeTab === 'files' && (
          <div className="tab-pane-two-col animated-fade-in">
            
            {/* Files Panel */}
            <div className="files-panel-inner">
              <div className="pane-section-header">
                <h3>Files & Proofs</h3>
                <button type="button" className="primary-action btn-sm" onClick={() => setActiveModal('file')}>
                  <Upload size={14} /> Upload File
                </button>
              </div>
              <div className="compact-list">
                {files.map((file) => (
                  <div className="compact-row" key={file.id}>
                    <div>
                      <strong>{file.original_name}</strong>
                      <span>{file.file_type} v{file.version}</span>
                      {file.notes && <small className="file-caption">"{file.notes}"</small>}
                    </div>
                    <div className="actions">
                      <span className={`status-pill status-${file.approval_status}`}>{navLabel(file.approval_status)}</span>
                      <button type="button" onClick={() => onOpenFile(`/files/${file.id}/preview`, 'preview', file.original_name)}>Preview</button>
                      <button type="button" onClick={() => onOpenFile(`/files/${file.id}/download`, 'download', file.original_name)}>Download</button>
                    </div>
                  </div>
                ))}
                {!files.length && <span className="empty">No files attached to this job brief.</span>}
              </div>
            </div>

            {/* Messages Panel */}
            <div className="messages-panel-inner">
              <div className="pane-section-header">
                <h3>Internal Discussions</h3>
                <button type="button" className="primary-action btn-sm" onClick={() => setActiveModal('message')}>
                  <Plus size={14} /> Add Note
                </button>
              </div>
              <div className="compact-list messages-list">
                {(job.messages || []).map((item) => (
                  <div className="compact-row msg-bubble" key={item.id}>
                    <div>
                      <strong>{item.user?.name || 'System'}</strong>
                      <p>{item.message}</p>
                    </div>
                    <span>{formatDate(item.created_at)}</span>
                  </div>
                ))}
                {!(job.messages || []).length && (
                  <span className="empty">No internal comments logged. Start the discussion!</span>
                )}
              </div>
            </div>
          </div>
        )}

        {/* PRODUCTION & MATERIALS TAB */}
        {activeTab === 'production' && (
          <div className="tab-pane-two-col animated-fade-in">
            
            {/* Assignments Panel */}
            <div className="production-subpanel">
              <div className="pane-section-header">
                <h3>Assignments & Ownership</h3>
                {canAssign && (
                  <button type="button" className="primary-action btn-sm" onClick={() => setActiveModal('assignment')}>
                    <UserPlus size={14} /> Reassign
                  </button>
                )}
              </div>
              <div className="compact-list">
                {assignments.map((asg) => (
                  <div className="compact-row" key={asg.id}>
                    <div>
                      <strong>{asg.department?.name}</strong>
                      <span>{asg.user?.name || 'Unassigned Staff'} · {asg.role_on_job || 'Task owner'}</span>
                    </div>
                    <span className={`status-pill status-${asg.status}`}>{navLabel(asg.status)}</span>
                  </div>
                ))}
                {!assignments.length && <span className="empty">No departments or operators assigned yet.</span>}
              </div>
            </div>

            {/* Production Runs Panel */}
            <div className="production-subpanel">
              <div className="pane-section-header">
                <h3>Production Runs</h3>
                {canProduce && (
                  <button type="button" className="primary-action btn-sm" onClick={() => setActiveModal('production')}>
                    <Plus size={14} /> Queue Run
                  </button>
                )}
              </div>
              <div className="compact-list">
                {productionRuns.map((run) => (
                  <div className="compact-row" key={run.id}>
                    <div>
                      <strong>{run.machine?.name || 'Manual Bench'}</strong>
                      <span>Operator: {run.operator?.name || 'Unassigned'} · Qty: {run.quantity_completed || 0}/{run.quantity_planned || 0}</span>
                    </div>
                    <span className={`status-pill status-${run.run_status}`}>{navLabel(run.run_status)}</span>
                  </div>
                ))}
                {!productionRuns.length && <span className="empty">No machine runs scheduled.</span>}
              </div>
            </div>

            {/* Material Usage Panel */}
            <div className="production-subpanel wide-col">
              <div className="pane-section-header">
                <h3>Material Stocks Consumed</h3>
                {canProduce && (
                  <button type="button" className="primary-action btn-sm" onClick={() => setActiveModal('material')}>
                    <Plus size={14} /> Record Material
                  </button>
                )}
              </div>
              <div className="compact-list">
                {(job.material_usages || job.materialUsages || []).map((usage) => (
                  <div className="compact-row" key={usage.id}>
                    <div>
                      <strong>{usage.material_name}</strong>
                      <span>Quantity: {usage.quantity} {usage.unit} · Unit Cost: {currency(usage.unit_cost)}</span>
                    </div>
                    <strong>{currency(usage.total_cost)}</strong>
                  </div>
                ))}
                {!(job.material_usages || job.materialUsages || []).length && (
                  <span className="empty">No material stocks recorded for this print run.</span>
                )}
              </div>
            </div>

          </div>
        )}

        {/* DELIVERY & FEEDBACK TAB */}
        {activeTab === 'delivery' && (
          <div className="tab-pane-two-col animated-fade-in">
            
            {/* Delivery Section */}
            <div className="delivery-pane-sub">
              <div className="pane-section-header">
                <h3>Fulfillment Dispatch</h3>
                {canDeliver && (
                  <button type="button" className="primary-action btn-sm" onClick={() => setActiveModal('delivery')}>
                    Update Delivery
                  </button>
                )}
              </div>
              <div className="compact-list">
                {deliveryRecords.map((record) => (
                  <div className="compact-row" key={record.id}>
                    <div>
                      <strong>{navLabel(record.delivery_status)}</strong>
                      <span>Recipient: {record.recipient_name || 'Not recorded'} · Phone: {record.recipient_phone || 'None'}</span>
                      {record.delivery_method && <small>Method: {record.delivery_method}</small>}
                      {record.notes && <small className="file-caption">"{record.notes}"</small>}
                    </div>
                    <span>{formatDate(record.delivered_at || record.dispatch_at || record.created_at)}</span>
                  </div>
                ))}
                {!deliveryRecords.length && <span className="empty">Fulfillment dispatch details not scheduled yet.</span>}
              </div>
            </div>

            {/* Feedback Section */}
            <div className="delivery-pane-sub">
              <div className="pane-section-header">
                <h3>Customer Feedback voice</h3>
              </div>
              <div className="compact-list">
                {(job.feedback || []).map((item) => (
                  <div className="compact-row" key={item.id}>
                    <div>
                      <strong>{item.feedback_type} {item.rating ? `· ${item.rating}/5 stars` : ''}</strong>
                      <p className="feedback-message">"{item.message || 'No feedback message.'}"</p>
                    </div>
                    {canReview ? (
                      <div className="actions feedback-actions">
                        <button type="button" className="btn-sm" onClick={() => reviewFeedback(item, 'reviewed')}>Reviewed</button>
                        <button type="button" className="btn-sm" onClick={() => reviewFeedback(item, 'resolved')}>Resolved</button>
                        <button type="button" className="btn-sm primary" onClick={() => reviewFeedback(item, 'published')}>Publish</button>
                      </div>
                    ) : (
                      <span className={`status-pill status-${item.resolution_status}`}>{navLabel(item.resolution_status)}</span>
                    )}
                  </div>
                ))}
                {!(job.feedback || []).length && (
                  <span className="empty">No customer feedback has been logged yet for this ticket.</span>
                )}
              </div>
            </div>
            
          </div>
        )}

      </div>

      {/* OVERLAY MODALS */}

      {/* Modal Backdrop */}
      {activeModal && modalRoot ? createPortal(
        <div className="modal-backdrop-wrap animated-fade-in" onClick={() => setActiveModal(null)}>
          <div className="modal-dialog-box" role="dialog" aria-modal="true" onClick={(e) => e.stopPropagation()}>
            <button className="modal-close-icon" onClick={() => setActiveModal(null)}><X size={18} /></button>
            
            {activeModal === 'file' && (
              <form onSubmit={uploadFile} className="modal-form">
                <h2>Upload Production File</h2>
                <p>Attach artwork proof or reference documents.</p>
                <Notice message={detailNotice} />
                <div className="form-group">
                  <label>File Type</label>
                  <select value={fileForm.file_type} onChange={(e) => setFileForm({ ...fileForm, file_type: e.target.value })}>
                    {canUploadArtwork(role) && <option value="artwork">Artwork</option>}
                    <option value="proof">Proof</option>
                    <option value="delivery_proof">Delivery Proof</option>
                    <option value="reference">Reference</option>
                  </select>
                </div>
                <div className="form-group">
                  <label>Select Files</label>
                  <input 
                    type="file" 
                    multiple 
                    required
                    onChange={(e) => setFileForm({ ...fileForm, files: Array.from(e.target.files || []) })} 
                  />
                </div>
                <div className="form-group">
                  <label>Notes</label>
                  <input 
                    type="text" 
                    placeholder="Enter short description notes" 
                    value={fileForm.notes} 
                    onChange={(e) => setFileForm({ ...fileForm, notes: e.target.value })} 
                  />
                </div>
                <div className="modal-submit-row">
                  <button type="button" className="ghost" onClick={() => setActiveModal(null)}>Cancel</button>
                  <button type="submit" disabled={pendingDetailAction === 'file'}>
                    {pendingDetailAction === 'file' ? 'Uploading…' : 'Upload'}
                  </button>
                </div>
              </form>
            )}

            {activeModal === 'message' && (
              <form onSubmit={submitMessage} className="modal-form">
                <h2>Add Internal Message</h2>
                <p>Log a status comment or instruction on the timeline.</p>
                <Notice message={detailNotice} />
                <div className="form-group">
                  <label>Message Notes</label>
                  <textarea 
                    required 
                    rows={4}
                    placeholder="Enter discussion notes here..." 
                    value={messageForm} 
                    onChange={(e) => setMessageForm(e.target.value)} 
                  />
                </div>
                <div className="modal-submit-row">
                  <button type="button" className="ghost" onClick={() => setActiveModal(null)}>Cancel</button>
                  <button type="submit" disabled={pendingDetailAction === 'message'}>
                    {pendingDetailAction === 'message' ? 'Posting…' : 'Post Message'}
                  </button>
                </div>
              </form>
            )}

            {activeModal === 'assignment' && (
              <form onSubmit={submitAssignment} className="modal-form">
                <h2>Assign Operational Owner</h2>
                <p>Select department and operator for next job stage.</p>
                <Notice message={detailNotice} />
                <div className="form-group">
                  <label>Department</label>
                  <select 
                    required 
                    value={assignmentForm.department_id} 
                    onChange={(e) => setAssignmentForm({ ...assignmentForm, department_id: e.target.value, user_id: '' })}
                  >
                    <option value="">Select Department</option>
                    {departments.map((dept) => <option key={dept.id} value={dept.id}>{dept.name}</option>)}
                  </select>
                </div>
                <div className="form-group">
                  <label>Assigned Operator</label>
                  <select 
                    value={assignmentForm.user_id} 
                    onChange={(e) => setAssignmentForm({ ...assignmentForm, user_id: e.target.value })}
                  >
                    <option value="">Any Operator</option>
                    {assignmentStaff.map((st) => <option key={st.id} value={st.id}>{st.name}</option>)}
                  </select>
                </div>
                <div className="form-group">
                  <label>Role on Job</label>
                  <input 
                    type="text" 
                    placeholder="e.g. Lead Designer, Print Operator"
                    value={assignmentForm.role_on_job} 
                    onChange={(e) => setAssignmentForm({ ...assignmentForm, role_on_job: e.target.value })} 
                  />
                </div>
                <div className="modal-submit-row">
                  <button type="button" className="ghost" onClick={() => setActiveModal(null)}>Cancel</button>
                  <button type="submit" disabled={pendingDetailAction === 'assignment'}>
                    {pendingDetailAction === 'assignment' ? 'Assigning…' : 'Save Assignment'}
                  </button>
                </div>
              </form>
            )}

            {activeModal === 'production' && (
              <form onSubmit={submitProductionRun} className="modal-form">
                <h2>Queue Production Machine Run</h2>
                <p>Register machine run and operator output.</p>
                <Notice message={detailNotice} />
                <div className="form-group">
                  <label>Machine</label>
                  <select 
                    required 
                    value={productionForm.machine_id} 
                    onChange={(e) => setProductionForm({ ...productionForm, machine_id: e.target.value })}
                  >
                    <option value="">Select Machine</option>
                    {machines.filter(m => m.is_active && m.status === 'available').map(m => (
                      <option key={m.id} value={m.id}>{m.name}</option>
                    ))}
                  </select>
                </div>
                <div className="form-group">
                  <label>Operator</label>
                  <select 
                    value={productionForm.operator_id} 
                    onChange={(e) => setProductionForm({ ...productionForm, operator_id: e.target.value })}
                  >
                    <option value="">Select Operator</option>
                    {staff.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                  </select>
                </div>
                <div className="form-group">
                  <label>Planned Output Quantity</label>
                  <input 
                    type="number" 
                    required
                    min="1"
                    value={productionForm.quantity_planned} 
                    onChange={(e) => setProductionForm({ ...productionForm, quantity_planned: e.target.value })} 
                  />
                </div>
                <div className="modal-submit-row">
                  <button type="button" className="ghost" onClick={() => setActiveModal(null)}>Cancel</button>
                  <button type="submit" disabled={pendingDetailAction === 'production'}>
                    {pendingDetailAction === 'production' ? 'Scheduling…' : 'Schedule Run'}
                  </button>
                </div>
              </form>
            )}

            {activeModal === 'material' && (
              <form onSubmit={submitMaterialUsage} className="modal-form">
                <h2>Record Material Stock Usage</h2>
                <p>Deduct used material items from store stock levels.</p>
                <Notice message={detailNotice} />
                <div className="form-group">
                  <label>Material Stock Item</label>
                  <select 
                    value={usageForm.material_stock_id} 
                    onChange={(e) => setUsageForm({ ...usageForm, material_stock_id: e.target.value })}
                  >
                    <option value="">Select stock item, or type name below</option>
                    {materials.map(m => (
                      <option key={m.id} value={m.id}>{m.sku} - {m.name} ({m.quantity_on_hand} {m.unit} left)</option>
                    ))}
                  </select>
                </div>
                <div className="form-group">
                  <label>Material Name (Override)</label>
                  <input 
                    type="text" 
                    placeholder="Enter manual material name if not in stock"
                    value={usageForm.material_name} 
                    onChange={(e) => setUsageForm({ ...usageForm, material_name: e.target.value })} 
                  />
                </div>
                <div className="form-group">
                  <label>Quantity Used</label>
                  <input 
                    type="number" 
                    required
                    step="0.01"
                    min="0.01"
                    value={usageForm.quantity} 
                    onChange={(e) => setUsageForm({ ...usageForm, quantity: e.target.value })} 
                  />
                </div>
                <div className="form-group-row">
                  <div className="form-group">
                    <label>Unit</label>
                    <input 
                      type="text" 
                      required
                      placeholder="e.g. sheets, rolls"
                      value={usageForm.unit} 
                      onChange={(e) => setUsageForm({ ...usageForm, unit: e.target.value })} 
                    />
                  </div>
                  <div className="form-group">
                    <label>Unit Cost (Override)</label>
                    <input 
                      type="number" 
                      step="0.01"
                      placeholder="NGN Cost"
                      value={usageForm.unit_cost} 
                      onChange={(e) => setUsageForm({ ...usageForm, unit_cost: e.target.value })} 
                    />
                  </div>
                </div>
                <div className="modal-submit-row">
                  <button type="button" className="ghost" onClick={() => setActiveModal(null)}>Cancel</button>
                  <button type="submit" disabled={pendingDetailAction === 'material'}>
                    {pendingDetailAction === 'material' ? 'Recording…' : 'Log Stock Usage'}
                  </button>
                </div>
              </form>
            )}

            {activeModal === 'delivery' && (
              <form className="modal-form" onSubmit={(e) => submitDelivery(e, 'dispatch')}>
                <h2>Update Delivery & Handoff</h2>
                <p>Record recipient dispatch details and fulfillment proof.</p>
                <Notice message={detailNotice} />
                <div className="form-group-row">
                  <div className="form-group">
                    <label>Delivery Method</label>
                    <input 
                      type="text" 
                      required
                      placeholder="e.g. Dispatch Bike, Customer Pickup"
                      value={deliveryForm.delivery_method} 
                      onChange={(e) => setDeliveryForm({ ...deliveryForm, delivery_method: e.target.value })} 
                    />
                  </div>
                  <div className="form-group">
                    <label>Recipient Name</label>
                    <input 
                      type="text" 
                      required
                      placeholder="Recipient Full Name"
                      value={deliveryForm.recipient_name} 
                      onChange={(e) => setDeliveryForm({ ...deliveryForm, recipient_name: e.target.value })} 
                    />
                  </div>
                </div>
                <div className="form-group-row">
                  <div className="form-group">
                    <label>Recipient Phone</label>
                    <input 
                      type="tel" 
                      placeholder="Phone number"
                      value={deliveryForm.recipient_phone} 
                      onChange={(e) => setDeliveryForm({ ...deliveryForm, recipient_phone: e.target.value })} 
                    />
                  </div>
                  <div className="form-group">
                    <label>Proof Attachment</label>
                    <select 
                      value={deliveryForm.proof_file_id} 
                      onChange={(e) => setDeliveryForm({ ...deliveryForm, proof_file_id: e.target.value })}
                    >
                      <option value="">No Proof File selected</option>
                      {files.map(f => <option key={f.id} value={f.id}>{f.original_name}</option>)}
                    </select>
                  </div>
                </div>
                <div className="form-group">
                  <label>Delivery Address & Notes</label>
                  <textarea 
                    placeholder="Enter dispatch notes or address"
                    value={deliveryForm.notes} 
                    onChange={(e) => setDeliveryForm({ ...deliveryForm, notes: e.target.value, delivery_address: e.target.value })} 
                  />
                </div>
                <div className="modal-submit-row">
                  <button type="button" className="ghost" onClick={() => setActiveModal(null)}>Cancel</button>
                  <button type="submit" disabled={Boolean(pendingDetailAction)}>
                    {pendingDetailAction === 'dispatch' ? 'Dispatching…' : 'Dispatch'}
                  </button>
                  <button 
                    type="button" 
                    className="primary"
                    disabled={Boolean(pendingDetailAction)}
                    onClick={(e) => submitDelivery(e, 'deliver')}
                  >
                    {pendingDetailAction === 'deliver' ? 'Delivering…' : 'Deliver'}
                  </button>
                </div>
              </form>
            )}

          </div>
        </div>,
        modalRoot,
      ) : null}
    </section>
  )
}

function Notice({ message }) {
  if (!message) return null
  const text = typeof message === 'string' ? message : message.text
  const tone = typeof message === 'string' ? 'error' : message.tone
  return (
    <div
      className={`notice notice-${tone}`}
      role={tone === 'error' ? 'alert' : 'status'}
      aria-live={tone === 'error' ? 'assertive' : 'polite'}
    >
      {text}
    </div>
  )
}
