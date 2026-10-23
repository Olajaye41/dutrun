import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { 
  LayoutDashboard, 
  Bell, 
  Mail,
  Briefcase, 
  FileText, 
  PlusCircle, 
  Users, 
  TrendingUp, 
  BarChart2, 
  Wrench, 
  Calendar, 
  Boxes, 
  ShoppingBag, 
  Activity, 
  UserCheck, 
  Layers, 
  LogOut, 
  Info, 
  RefreshCw, 
  Sun, 
  Moon, 
  Search,
  CheckCircle,
  Menu,
  X,
  Eye,
  EyeOff,
  Command,
  User,
  Settings,
  HelpCircle,
  Check,
  Clock,
  AlertCircle,
  XCircle,
  UserX
} from 'lucide-react'
import './App.css'
import Notice from './components/Notice.jsx'

// Modular imports
import { 
  fallbackRoles, 
  roleProfiles, 
  emptyCustomer, 
  emptySalesActivity, 
  emptySalesPipelineMove, 
  emptyMachine, 
  emptyMaterial, 
  emptySchedule, 
  emptyPurchase, 
  emptyStaffForm 
} from './utils/constants.js'

import { 
  invoiceToForm,
  salesActivityToForm, 
  salesPipelineMoveToForm, 
  staffToForm, 
  machineToForm, 
  materialToForm, 
  scheduleToForm, 
  purchaseToForm, 
  clean, 
  navLabel, 
  compareInvoices, 
  roleList, 
  primaryRole, 
  userHasRole, 
  canUploadArtwork, 
  mergedRoleProfile, 
  roleLabel, 
  formatDate, 
  currency,
  isActiveJob,
  isDelayedJob,
  isSameCalendarDay,
  isWithinDays,
  jobDeadlineLabel,
  jobStageForStatus,
  getJobBlockers,
  compareJobsByAttention,
  uniqueById, 
  sumBy
} from './utils/helpers.js'
import {
  cloneInvoiceForm,
  createInvoiceDraft,
  invoiceDraftStorageKey,
  readInvoiceDrafts,
  writeInvoiceDrafts
} from './utils/invoiceDrafts.js'

import OverviewSection from './pages/Overview.jsx'
import JobSection, { PrintQueueSection, AssignmentsSection, BottlenecksSection } from './pages/Jobs.jsx'
import JobDetail from './pages/JobDetail.jsx'
import InvoiceSection from './pages/Invoices.jsx'
import SalesHub from './pages/SalesHub.jsx'
import InventorySection from './pages/Inventory.jsx'
import PurchasingSection from './pages/Purchasing.jsx'
import ReportSection from './pages/Reports.jsx'
import { CustomersSection, EntrySection } from './pages/Customers.jsx'
import StaffSection from './pages/Staff.jsx'
import MachinesSection from './pages/Machines.jsx'
import CapacitySection from './pages/Capacity.jsx'
import AuditSection from './pages/Audit.jsx'
import DepartmentsSection from './pages/Departments.jsx'
import WebmailSection from './pages/Webmail.jsx'
import RemoteWorkersSection from './pages/RemoteWorkers.jsx'
import RemoteClockIn from './pages/RemoteClockIn.jsx'
import SiteAnalyticsSection from './pages/SiteAnalytics.jsx'

const API_BASE = import.meta.env.VITE_API_BASE_URL || '/api'
const emptyDepartment = { id: null, name: '', slug: '', sort_order: '', is_active: true }

const navIcons = {
  overview: LayoutDashboard,
  notifications: Bell,
  webmail: Mail,
  jobs: Briefcase,
  'design-jobs': Briefcase,
  'print-queue': Briefcase,
  finishing: Briefcase,
  delivery: Briefcase,
  invoices: FileText,
  entry: PlusCircle,
  customers: Users,
  'sales-hub': TrendingUp,
  reports: BarChart2,
  machines: Wrench,
  capacity: Calendar,
  inventory: Boxes,
  purchasing: ShoppingBag,
  audit: Activity,
  staff: UserCheck,
  departments: Layers,
  'remote-workers': UserCheck,
  'site-analytics': BarChart2,
}

function normalizePageHash(hash) {
  const page = String(hash || '').replace(/^#/, '') || 'overview'
  if (page === 'job') return 'jobs'
  return page
}

function App() {
  const [token, setToken] = useState(() => localStorage.getItem('dutrun_admin_token') || '')
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false)
  const [isMobile, setIsMobile] = useState(() => window.innerWidth <= 920)
  
  // Theme state
  const [darkMode, setDarkMode] = useState(() => localStorage.getItem('dutrun_theme') === 'dark')

  // Modern UI states
  const [showPassword, setShowPassword] = useState(false)
  const [rememberMe, setRememberMe] = useState(() => localStorage.getItem('dutrun_remember_me') === 'true')
  const [searchPaletteOpen, setSearchPaletteOpen] = useState(false)
  const [paletteQuery, setPaletteQuery] = useState('')
  const [notifDropdownOpen, setNotifDropdownOpen] = useState(false)
  const [toastMessage, setToastMessage] = useState(null)
  const [mobileTopbarActionsOpen, setMobileTopbarActionsOpen] = useState(false)
  
  // Audit Checklist compliance states
  const [showShortcutGuide, setShowShortcutGuide] = useState(false)
  const [userMenuOpen, setUserMenuOpen] = useState(false)
  const [appLoading, setAppLoading] = useState(false)

  useEffect(() => {
    function handleResize() {
      setIsMobile(window.innerWidth <= 920)
      if (window.innerWidth > 640) {
        setMobileTopbarActionsOpen(false)
      }
    }
    window.addEventListener('resize', handleResize)
    return () => window.removeEventListener('resize', handleResize)
  }, [])

  useEffect(() => {
    if (!mobileTopbarActionsOpen) {
      setNotifDropdownOpen(false)
      setUserMenuOpen(false)
    }
  }, [mobileTopbarActionsOpen])

  useEffect(() => {
    if (darkMode) {
      document.documentElement.classList.add('dark-theme')
      document.documentElement.classList.add('dark')
      localStorage.setItem('dutrun_theme', 'dark')
    } else {
      document.documentElement.classList.remove('dark-theme')
      document.documentElement.classList.remove('dark')
      localStorage.setItem('dutrun_theme', 'light')
    }
  }, [darkMode])

  const [user, setUser] = useState(null)
  const [dashboard, setDashboard] = useState(null)
  const [departments, setDepartments] = useState([])
  const [departmentForm, setDepartmentForm] = useState(emptyDepartment)
  const [jobs, setJobs] = useState([])
  const [productionJobs, setProductionJobs] = useState([])
  const [invoices, setInvoices] = useState([])
  const [customers, setCustomers] = useState([])
  const [salesActivities, setSalesActivities] = useState([])
  const [salesPipeline, setSalesPipeline] = useState(null)
  const [staff, setStaff] = useState([])
  const [roles, setRoles] = useState(fallbackRoles)
  const [machines, setMachines] = useState([])
  const [materials, setMaterials] = useState([])
  const [machineSchedules, setMachineSchedules] = useState([])
  const [purchaseOrders, setPurchaseOrders] = useState([])
  const [reorderSuggestions, setReorderSuggestions] = useState([])
  const [auditLogs, setAuditLogs] = useState([])
  const [notifications, setNotifications] = useState([])
  const [unreadCount, setUnreadCount] = useState(0)
  const [webmailAccounts, setWebmailAccounts] = useState([])
  const [webmailMeta, setWebmailMeta] = useState({ configured: false, domain: 'dutrun.com.ng', can_manage: false, cpanel_error: null, webmail_url: '' })
  const [remoteWorkers, setRemoteWorkers] = useState([])
  const [remoteWorkerMeta, setRemoteWorkerMeta] = useState({ work_date: '', timezone: 'Africa/Lagos' })
  const [selectedJob, setSelectedJob] = useState(null)
  
  // Forms state
  const [invoiceForm, setInvoiceForm] = useState(() => cloneInvoiceForm())
  const [invoiceDrafts, setInvoiceDrafts] = useState([])
  const [activeInvoiceDraftId, setActiveInvoiceDraftId] = useState(null)
  const [paymentForm, setPaymentForm] = useState({ invoice_id: '', amount: '', method: 'bank_transfer', reference: '', note: '' })
  const [invoiceModal, setInvoiceModal] = useState(null)
  const [machineForm, setMachineForm] = useState(emptyMachine)
  const [materialForm, setMaterialForm] = useState(emptyMaterial)
  const [scheduleForm, setScheduleForm] = useState(emptySchedule)
  const [purchaseForm, setPurchaseForm] = useState(emptyPurchase)
  const [report, setReport] = useState({ slug: 'production-daily', from: '', to: '', data: null })
  const [message, setMessage] = useState(null)
  const [pendingActions, setPendingActions] = useState({})
  const [confirmation, setConfirmation] = useState(null)
  const [actionNotes, setActionNotes] = useState('')
  const [confirmationValue, setConfirmationValue] = useState('')
  const [showRoleGuide, setShowRoleGuide] = useState(false)
  const [pushPermission, setPushPermission] = useState(() => (typeof Notification !== 'undefined' ? Notification.permission : 'unsupported'))
  const [activePage, setActivePage] = useState(() => normalizePageHash(window.location.hash))
  const [login, setLogin] = useState({ email: '', password: '' })
  const [customerForm, setCustomerForm] = useState(emptyCustomer)
  const [salesActivityForm, setSalesActivityForm] = useState(emptySalesActivity)
  const [salesPipelineMoveForm, setSalesPipelineMoveForm] = useState(emptySalesPipelineMove)
  const [staffForm, setStaffForm] = useState(emptyStaffForm)
  const [jobForm, setJobForm] = useState({ customer_id: '', invoice_id: '', title: '', job_type: 'Printing', priority: 'normal', deadline_at: '', description: '' })
  const [jobArtworkForm, setJobArtworkForm] = useState({ notes: '', files: [] })

  const invoiceDraftKey = invoiceDraftStorageKey(user)

  useEffect(() => {
    if (!invoiceDraftKey) return undefined

    function syncDrafts(event) {
      if (event.key === invoiceDraftKey) {
        setInvoiceDrafts(readInvoiceDrafts(user))
      }
    }

    window.addEventListener('storage', syncDrafts)
    return () => window.removeEventListener('storage', syncDrafts)
  }, [invoiceDraftKey, user])

  useEffect(() => {
    setMobileTopbarActionsOpen(false)
  }, [activePage])
  
  const lastFocusedElement = useRef(null)
  const notificationIdsRef = useRef(new Set())
  const browserAlertedIdsRef = useRef(new Set())
  const loadNotificationsRef = useRef(null)
  const apiRef = useRef(null)

  const profile = mergedRoleProfile(user)
  const authHeaders = useMemo(() => (token ? { Authorization: `Bearer ${token}` } : {}), [token])
  const isBusy = (key) => Boolean(pendingActions[key])

  function notify(text, tone = 'success') {
    setMessage(text ? { text, tone } : null)
    // Clear status notice banners automatically after 4 seconds
    if (text && tone === 'success') {
      setTimeout(() => setMessage(null), 4000)
    }
  }

  async function runTask(key, task, successMessage = '') {
    if (pendingActions[key]) return false
    setPendingActions((current) => ({ ...current, [key]: true }))
    setMessage(null)
    try {
      const result = await task()
      if (successMessage) notify(successMessage)
      return result
    } catch (error) {
      notify(error.message || 'Something went wrong. Please try again.', 'error')
      return false
    } finally {
      setPendingActions((current) => {
        const next = { ...current }
        delete next[key]
        return next
      })
    }
  }

  function persistInvoiceDrafts(nextDrafts) {
    writeInvoiceDrafts(user, nextDrafts)
    setInvoiceDrafts(nextDrafts)
  }

  async function runTaskWithFeedback(key, task, successMessage = '') {
    if (pendingActions[key]) {
      return {
        ok: false,
        tone: 'error',
        message: 'This request is already in progress.',
      }
    }

    setPendingActions((current) => ({ ...current, [key]: true }))
    setMessage(null)

    try {
      const data = await task()
      if (successMessage) notify(successMessage)
      return {
        ok: true,
        tone: 'success',
        message: successMessage,
        data,
      }
    } catch (error) {
      const errorMessage = error.message || 'Something went wrong. Please try again.'
      notify(errorMessage, 'error')
      return {
        ok: false,
        tone: 'error',
        message: errorMessage,
      }
    } finally {
      setPendingActions((current) => {
        const next = { ...current }
        delete next[key]
        return next
      })
    }
  }

  const api = useCallback(async (path, options = {}) => {
    const isForm = options.body instanceof FormData
    const response = await fetch(`${API_BASE}${path}`, {
      ...options,
      headers: {
        Accept: 'application/json',
        ...(isForm ? {} : { 'Content-Type': 'application/json' }),
        ...authHeaders,
        ...(options.headers || {}),
      },
    })
    const json = await response.json().catch(() => ({}))
    if (!response.ok) {
      const validationMessage = Object.values(json.errors || {}).flat().find(Boolean)
      throw new Error(validationMessage || json.message || 'Request failed')
    }
    return json
  }, [authHeaders])

  useEffect(() => {
    apiRef.current = api
  }, [api])

  const loadNotifications = useCallback(async ({ silentPush = false } = {}) => {
    const data = await apiRef.current('/notifications?limit=12')
    const nextNotifications = data.data || []
    const nextIds = new Set(nextNotifications.map((item) => String(item.id)))
    if (silentPush && typeof Notification !== 'undefined' && Notification.permission === 'granted') {
      nextNotifications
        .filter((item) => !item.read_at && !browserAlertedIdsRef.current.has(String(item.id)))
        .slice(0, 3)
        .forEach((item) => {
          try {
            new Notification(item.title || 'Dutrun notification', {
              body: item.body || item.job_ticket?.title || 'You have a new update.',
              icon: '/dutrun-logo.png',
            })
            browserAlertedIdsRef.current.add(String(item.id))
          } catch {
            notify(item.title || 'You have a new notification.', 'error')
          }
        })
    }
    notificationIdsRef.current = nextIds
    nextNotifications.forEach((item) => {
      if (item.read_at) browserAlertedIdsRef.current.delete(String(item.id))
    })
    setNotifications(nextNotifications)
    setUnreadCount(data.unread_count || 0)
  }, [])

  useEffect(() => {
    loadNotificationsRef.current = loadNotifications
  }, [loadNotifications])

  async function loadAllInvoices() {
    const invoices = []
    let page = 1
    let response

    do {
      response = await api(`/invoices?per_page=100&page=${page}`)
      invoices.push(...(response.data || []))
      page += 1
    } while (page <= Math.max(1, Number(response.last_page || 1)))

    return invoices
  }

  async function loadAll() {
    if (!token) return

    const me = await api('/me')
    const nextUser = me.user
    const nextProfile = mergedRoleProfile(nextUser)
    setUser(nextUser)
    setInvoiceDrafts(readInvoiceDrafts(nextUser))
    setMessage(null)

    const requests = [
      api(`/departments${userHasRole(nextUser, 'superadmin') ? '?include_inactive=1' : ''}`).then((data) => setDepartments(data.data || [])),
      loadNotifications(),
      (nextProfile.canJobs || nextProfile.jobFocus) ? api('/jobs?per_page=80').then((data) => setJobs(data.data || [])) : Promise.resolve(setJobs([])),
      nextProfile.canDashboard ? api('/dashboard').then((data) => setDashboard(data)) : Promise.resolve(setDashboard(null)),
      nextProfile.canCustomers ? api('/customers?per_page=80').then((data) => setCustomers((current) => mergeById(data.data || [], current))) : Promise.resolve(setCustomers([])),
      nextProfile.canInvoices ? loadAllInvoices().then(setInvoices) : Promise.resolve(setInvoices([])),
      nextProfile.canSalesHub ? api('/sales-activities?per_page=80').then((data) => setSalesActivities(data.data || [])) : Promise.resolve(setSalesActivities([])),
      nextProfile.canSalesHub ? api('/sales-pipeline').then((data) => setSalesPipeline(data.data || null)) : Promise.resolve(setSalesPipeline(null)),
      nextProfile.canProduction ? api('/production/queue').then((data) => setProductionJobs(data.data || [])) : Promise.resolve(setProductionJobs([])),
      nextProfile.canMachines ? api('/machines?include_inactive=1').then((data) => setMachines(data.data || [])) : Promise.resolve(setMachines([])),
      nextProfile.canCapacity ? api('/machine-schedules').then((data) => setMachineSchedules(data.data || [])) : Promise.resolve(setMachineSchedules([])),
      nextProfile.canInventory ? api('/material-stocks?include_inactive=1').then((data) => setMaterials(data.data || [])) : Promise.resolve(setMaterials([])),
      nextProfile.canPurchasing ? api('/purchase-orders?per_page=80').then((data) => setPurchaseOrders(data.data || [])) : Promise.resolve(setPurchaseOrders([])),
      nextProfile.canPurchasing ? api('/reorder-suggestions').then((data) => setReorderSuggestions(data.data || [])) : Promise.resolve(setReorderSuggestions([])),
      nextProfile.canAudit ? api('/audit-logs?per_page=40').then((data) => setAuditLogs(data.data || [])) : Promise.resolve(setAuditLogs([])),
      nextProfile.canWebmail ? api('/webmail/accounts').then((data) => {
        setWebmailAccounts(data.data || [])
        setWebmailMeta(data.meta || { configured: false, domain: 'dutrun.com.ng', can_manage: false, cpanel_error: null, webmail_url: '' })
      }) : Promise.resolve().then(() => {
        setWebmailAccounts([])
        setWebmailMeta({ configured: false, domain: 'dutrun.com.ng', can_manage: false, cpanel_error: null, webmail_url: '' })
      }),
      userHasRole(nextUser, ['superadmin', 'operations_manager', 'admin']) ? api('/remote-workers').then((data) => {
        setRemoteWorkers(data.data || [])
        setRemoteWorkerMeta(data.meta || { work_date: '', timezone: 'Africa/Lagos' })
      }) : Promise.resolve().then(() => {
        setRemoteWorkers([])
        setRemoteWorkerMeta({ work_date: '', timezone: 'Africa/Lagos' })
      }),
    ]

    if (userHasRole(nextUser, 'superadmin')) {
      requests.push(api('/roles').then((data) => setRoles(data.data || fallbackRoles)))
      requests.push(api('/users').then((data) => setStaff(data.data || [])))
    } else if (userHasRole(nextUser, ['operations_manager', 'admin'])) {
      requests.push(api('/staff').then((data) => setStaff(data.data || [])))
    } else {
      setStaff([])
    }

    await Promise.all(requests)
  }

  function mergeById(primary = [], secondary = []) {
    const seen = new Set()
    return [...primary, ...secondary].filter((item) => {
      if (!item?.id || seen.has(item.id)) return false
      seen.add(item.id)
      return true
    })
  }

  useEffect(() => {
    let active = true
    Promise.resolve().then(loadAll).catch((error) => {
      if (!active) return
      notify(error.message, 'error')
      if (error.message === 'Unauthenticated.') {
        localStorage.removeItem('dutrun_admin_token')
        setToken('')
      }
    })
    return () => {
      active = false
    }
  }, [token])

  useEffect(() => {
    if (!token) return undefined
    const timer = window.setInterval(() => {
      loadNotificationsRef.current?.({ silentPush: true })?.catch(() => {})
    }, 60000)
    return () => window.clearInterval(timer)
  }, [token])

  useEffect(() => {
    function syncHash() {
      const page = normalizePageHash(window.location.hash)
      setActivePage(page)
    }
    window.addEventListener('hashchange', syncHash)
    return () => window.removeEventListener('hashchange', syncHash)
  }, [])

  // Command palette hotkey listener
  useEffect(() => {
    function handleKeydown(event) {
      if ((event.metaKey || event.ctrlKey) && event.key === 'k') {
        event.preventDefault()
        setSearchPaletteOpen((prev) => !prev)
        setPaletteQuery('')
      }
      if (event.key === '/' && 
          document.activeElement.tagName !== 'INPUT' && 
          document.activeElement.tagName !== 'TEXTAREA') {
        event.preventDefault()
        setSearchPaletteOpen(true)
        setPaletteQuery('')
      }
      if (event.key === '?' && 
          document.activeElement.tagName !== 'INPUT' && 
          document.activeElement.tagName !== 'TEXTAREA') {
        event.preventDefault()
        setShowShortcutGuide(true)
      }
    }
    window.addEventListener('keydown', handleKeydown)
    return () => window.removeEventListener('keydown', handleKeydown)
  }, [])

  // Load remember me email
  useEffect(() => {
    const savedEmail = localStorage.getItem('dutrun_remembered_email')
    if (savedEmail) {
      setLogin((curr) => ({ ...curr, email: savedEmail }))
    }
  }, [])

  // Login handler
  async function handleLogin(event) {
    event.preventDefault()
    await runTask('login', async () => {
      const data = await api('/login', { method: 'POST', body: JSON.stringify(login) })
      if (rememberMe) {
        localStorage.setItem('dutrun_remembered_email', login.email)
        localStorage.setItem('dutrun_remember_me', 'true')
      } else {
        localStorage.removeItem('dutrun_remembered_email')
        localStorage.setItem('dutrun_remember_me', 'false')
      }
      localStorage.setItem('dutrun_admin_token', data.token)
      setToken(data.token)
      setUser(data.user)
    })
  }

  async function handleLogout() {
    await api('/logout', { method: 'POST' }).catch(() => {})
    localStorage.removeItem('dutrun_admin_token')
    setToken('')
    setUser(null)
    setInvoiceDrafts([])
    setActiveInvoiceDraftId(null)
    setInvoiceForm(cloneInvoiceForm())
  }

  const handlePageSwitch = useCallback((page) => {
    setAppLoading(true)
    setActivePage(page)
    window.location.hash = `#${page}`
    setTimeout(() => {
      setAppLoading(false)
    }, 450)
  }, [])

  // Database Save Callbacks passed to subpages
  async function saveCustomer(event) {
    event.preventDefault()
    return runTask('customer-form', async () => {
      const path = customerForm.id ? `/customers/${customerForm.id}` : '/customers'
      const method = customerForm.id ? 'PATCH' : 'POST'
      const data = await api(path, { method, body: JSON.stringify(clean(customerForm)) })
      setCustomers((current) => customerForm.id
        ? current.map((c) => c.id === data.data.id ? data.data : c)
        : [data.data, ...current])
      setCustomerForm(emptyCustomer)
      await loadAll()
    }, customerForm.id ? 'Customer updated.' : 'Customer created.')
  }

  async function saveSalesActivity(event) {
    event.preventDefault()
    return runTask('sales-activity-form', async () => {
      const path = salesActivityForm.id ? `/sales-activities/${salesActivityForm.id}` : '/sales-activities'
      const method = salesActivityForm.id ? 'PATCH' : 'POST'
      const payload = clean({
        ...salesActivityForm,
        customer_id: Number(salesActivityForm.customer_id),
      })
      const data = await api(path, { method, body: JSON.stringify(payload) })
      setSalesActivities((current) => mergeById([data.data], current))
      setSalesActivityForm(emptySalesActivity)
      await loadAll()
    }, salesActivityForm.id ? 'Sales activity updated.' : 'Sales activity logged.')
  }

  async function saveSalesPipelineMove(event) {
    event.preventDefault()
    return runTask(`sales-stage-${salesPipelineMoveForm.customer_id || 'new'}`, async () => {
      const customerId = Number(salesPipelineMoveForm.customer_id)
      const payload = clean({
        ...salesPipelineMoveForm,
        customer_id: undefined,
        target_stage: salesPipelineMoveForm.target_stage,
        expected_close_date: salesPipelineMoveForm.expected_close_date || null,
        contract_signed_at: salesPipelineMoveForm.contract_signed_at || null,
        deal_value: salesPipelineMoveForm.deal_value || null,
        final_value: salesPipelineMoveForm.final_value || null,
      })
      const data = await api(`/customers/${customerId}/sales-stage`, {
        method: 'PATCH',
        body: JSON.stringify(payload),
      })
      setCustomers((current) => mergeById([data.data], current))
      setSalesPipelineMoveForm(emptySalesPipelineMove)
      await loadAll()
    }, 'Sales stage updated.')
  }

  async function createJob(event) {
    event.preventDefault()
    return runTask('job-form', async () => {
      const data = await api('/jobs', {
        method: 'POST',
        body: JSON.stringify({
          ...jobForm,
          customer_id: Number(jobForm.customer_id),
          invoice_id: jobForm.invoice_id ? Number(jobForm.invoice_id) : null,
          deadline_at: jobForm.deadline_at || null,
          items: [{ description: jobForm.title, quantity: 1, unit: 'job', unit_price: 0 }],
        }),
      })
      const createdJob = data.data
      setJobs((current) => [createdJob, ...current])
      setJobForm({ customer_id: '', invoice_id: '', title: '', job_type: 'Printing', priority: 'normal', deadline_at: '', description: '' })
      await loadAll()
    }, 'Job ticket created successfully.')
  }

  async function saveMachine(event) {
    event.preventDefault()
    return runTask('machine-form', async () => {
      const path = machineForm.id ? `/machines/${machineForm.id}` : '/machines'
      const method = machineForm.id ? 'PATCH' : 'POST'
      const data = await api(path, { method, body: JSON.stringify(clean(machineForm)) })
      setMachines((current) => machineForm.id
        ? current.map((m) => m.id === data.data.id ? data.data : m)
        : [data.data, ...current])
      setMachineForm(emptyMachine)
      await loadAll()
    }, machineForm.id ? 'Machine updated.' : 'Machine registered.')
  }

  async function saveDepartment(event) {
    event.preventDefault()
    return runTask('department-form', async () => {
      const path = departmentForm.id ? `/departments/${departmentForm.id}` : '/departments'
      const method = departmentForm.id ? 'PATCH' : 'POST'
      const payload = clean({
        ...departmentForm,
        sort_order: departmentForm.sort_order === '' ? undefined : Number(departmentForm.sort_order),
      })
      const data = await api(path, { method, body: JSON.stringify(payload) })
      setDepartments((current) => departmentForm.id
        ? current.map((department) => department.id === data.data.id ? data.data : department)
        : [...current, data.data].sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0)))
      setDepartmentForm(emptyDepartment)
      await loadAll()
    }, departmentForm.id ? 'Department updated.' : 'Department created.')
  }

  async function saveMaterial(event) {
    event.preventDefault()
    return runTask('material-form', async () => {
      const path = materialForm.id ? `/material-stocks/${materialForm.id}` : '/material-stocks'
      const method = materialForm.id ? 'PATCH' : 'POST'
      const data = await api(path, { method, body: JSON.stringify(clean(materialForm)) })
      setMaterials((current) => materialForm.id
        ? current.map((m) => m.id === data.data.id ? data.data : m)
        : [data.data, ...current])
      setMaterialForm(emptyMaterial)
      await loadAll()
    }, materialForm.id ? 'Material updated.' : 'Material saved.')
  }

  async function saveSchedule(event) {
    event.preventDefault()
    return runTask('schedule-form', async () => {
      const path = scheduleForm.id ? `/machine-schedules/${scheduleForm.id}` : '/machine-schedules'
      const method = scheduleForm.id ? 'PATCH' : 'POST'
      const data = await api(path, { method, body: JSON.stringify(clean(scheduleForm)) })
      setMachineSchedules((current) => scheduleForm.id
        ? current.map((s) => s.id === data.data.id ? data.data : s)
        : [data.data, ...current])
      setScheduleForm(emptySchedule)
      await loadAll()
    }, scheduleForm.id ? 'Booking updated.' : 'Booking created.')
  }

  async function savePurchase(event) {
    event.preventDefault()
    return runTask('purchase-form', async () => {
      const path = purchaseForm.id ? `/purchase-orders/${purchaseForm.id}` : '/purchase-orders'
      const method = purchaseForm.id ? 'PATCH' : 'POST'
      const data = await api(path, { method, body: JSON.stringify(clean(purchaseForm)) })
      setPurchaseOrders((current) => purchaseForm.id
        ? current.map((p) => p.id === data.data.id ? data.data : p)
        : [data.data, ...current])
      setPurchaseForm(emptyPurchase)
      await loadAll()
    }, purchaseForm.id ? 'Order updated.' : 'PO request created.')
  }

  async function acceptPurchaseOrder(order) {
    return runTask(`purchase-order-${order.id}`, async () => {
      const nextStatus = order.status === 'requested' ? 'ordered' : 'requested'
      const data = await api(`/purchase-orders/${order.id}`, {
        method: 'PATCH',
        body: JSON.stringify({ status: nextStatus })
      })
      setPurchaseOrders((current) => current.map((p) => p.id === data.data.id ? data.data : p))
      await loadAll()
    }, 'Purchase order updated.')
  }

  async function requestPurchaseReceipt(order) {
    setConfirmation({
      kind: 'purchase-receipt',
      title: 'Confirm Material Receipt',
      description: `Confirm arrival of ${order.quantity} units of ${order.material_stock?.name} from ${order.supplier_name}.`,
      confirmLabel: 'Receive Stock',
      order
    })
  }

  async function saveStaff(event) {
    event.preventDefault()
    return runTask('staff-form', async () => {
      const normalizedRoles = Array.from(new Set([
        staffForm.role,
        ...(Array.isArray(staffForm.roles) ? staffForm.roles : []),
      ].filter(Boolean)))
      const payload = clean({
        ...staffForm,
        role: staffForm.role || normalizedRoles[0],
        roles: normalizedRoles,
      })
      const path = staffForm.id ? `/users/${staffForm.id}` : '/users'
      const method = staffForm.id ? 'PATCH' : 'POST'
      const data = await api(path, { method, body: JSON.stringify(payload) })
      setStaff((current) => staffForm.id
        ? current.map((s) => s.id === data.data.id ? data.data : s)
        : [data.data, ...current])
      setStaffForm(emptyStaffForm)
      await loadAll()
    }, staffForm.id ? 'Staff updated.' : 'Account created.')
  }

  async function adjustStaffSalary(member, adjustment) {
    return runTask(`staff-salary-${member.id}`, async () => {
      const data = await api(`/users/${member.id}/salary-adjustments`, {
        method: 'POST',
        body: JSON.stringify(adjustment)
      })
      setStaff((current) => current.map((s) => s.id === data.data.id ? data.data : s))
      await loadAll()
    }, 'Salary ledger updated.')
  }

  async function updateStaffRoles(member, nextRoles) {
    return runTask(`staff-roles-${member.id}`, async () => {
      const data = await api(`/users/${member.id}/roles`, {
        method: 'PATCH',
        body: JSON.stringify({ roles: nextRoles })
      })
      setStaff((current) => current.map((s) => s.id === data.data.id ? data.data : s))
      await loadAll()
    }, 'Access roles updated.')
  }

  async function requestStaffAction(member, action) {
    const isReset = action === 'reset-password'
    setConfirmation({
      kind: 'staff-action',
      title: isReset ? 'Reset Temporary Password' : 'Deactivate Staff Account',
      description: isReset 
        ? `Enter a temporary password for ${member.name}.` 
        : `Are you sure you want to deactivate ${member.name}'s login credentials?`,
      confirmLabel: isReset ? 'Save PW' : 'Deactivate',
      requiresValue: isReset,
      inputType: 'password',
      action,
      member
    })
  }

  async function saveWebmailAccount(form) {
    const successMessage = form.id ? 'Mailbox updated.' : 'Mailbox created.'
    return runTaskWithFeedback('webmail-form', async () => {
      const payload = clean({
        local_part: form.local_part?.trim().toLowerCase(),
        quota_mb: form.quota_mb ? Number(form.quota_mb) : undefined,
        password: form.password || undefined,
        password_confirmation: form.password_confirmation || undefined,
      })
      const path = form.id ? `/webmail/accounts/${form.id}` : '/webmail/accounts'
      const method = form.id ? 'PATCH' : 'POST'
      await api(path, { method, body: JSON.stringify(payload) })
      await loadAll()
    }, successMessage)
  }

  async function saveWebmailPassword(account, payload) {
    const successMessage = account.is_self ? 'Your mailbox password has been updated.' : 'Mailbox password updated.'
    return runTaskWithFeedback(`webmail-password-${account.id}`, async () => {
      await api(`/webmail/accounts/${account.id}/password`, {
        method: 'PATCH',
        body: JSON.stringify(payload),
      })
      await loadAll()
    }, successMessage)
  }

  async function deleteWebmailAccount(account) {
    return runTaskWithFeedback(`webmail-delete-${account.id}`, async () => {
      await api(`/webmail/accounts/${account.id}`, { method: 'DELETE' })
      await loadAll()
    }, 'Mailbox deleted.')
  }

  async function saveRemoteWorker(event, form) {
    event.preventDefault()
    return runTaskWithFeedback('remote-worker-form', async () => {
      const path = form.id ? `/remote-workers/${form.id}` : '/remote-workers'
      const method = form.id ? 'PATCH' : 'POST'
      await api(path, { method, body: JSON.stringify(clean(form)) })
      await loadAll()
    }, form.id ? 'Remote worker updated.' : 'Remote worker added.')
  }

  async function deactivateRemoteWorker(worker) {
    if (!window.confirm(`Deactivate ${worker.name}? Their attendance history will remain available.`)) return
    return runTaskWithFeedback(`remote-worker-deactivate-${worker.id}`, async () => {
      await api(`/remote-workers/${worker.id}`, { method: 'DELETE' })
      await loadAll()
    }, 'Remote worker deactivated.')
  }

  async function viewRemoteWorkerCode(worker) {
    return runTaskWithFeedback(`remote-worker-code-${worker.id}`, async () => {
      return api(`/remote-workers/${worker.id}/clock-in-code`)
    }, 'Clock-in code opened.')
  }

  async function fetchRemoteWorkerHistory(worker, filters = {}) {
    const params = new URLSearchParams()
    if (filters.from) params.set('from', filters.from)
    if (filters.to) params.set('to', filters.to)
    const query = params.toString()

    return api(`/remote-workers/${worker.id}/clock-ins${query ? `?${query}` : ''}`)
  }

  async function loadReport(event) {
    event.preventDefault()
    const params = new URLSearchParams()
    if (report.from) params.set('from', report.from)
    if (report.to) params.set('to', report.to)
    const query = params.toString()
    const path = `/reports/${report.slug}${query ? `?${query}` : ''}`
    
    return runTask('report-load', async () => {
      const data = await api(path)
      setReport((curr) => ({ ...curr, data }))
    }, 'Report metrics generated.')
  }

  function exportReport(format) {
    const params = new URLSearchParams()
    if (report.from) params.set('from', report.from)
    if (report.to) params.set('to', report.to)
    params.set('format', format)
    const path = `/reports/${report.slug}?${params.toString()}`
    openAuthenticatedFile(path, {
      fallbackName: `${report.slug}.${format === 'xlsx' ? 'xlsx' : format}`,
      openInNewTab: format === 'pdf',
    }).catch((error) => {
      notify(error.message || 'Unable to export report.', 'error')
    })
  }

  // Jobs moves, status confirmations and details handlers
  function handleOpenJob(job) {
    setSelectedJob(job)
    setActivePage('job-detail')
    window.location.hash = '#job-detail'
  }

  async function handleMoveJob(job, status, event) {
    if (event) event.stopPropagation()
    const requiresNotes = status === 'cancelled'
    const isHandoff = ['print', 'finish', 'delivery', 'complete'].includes(jobStageForStatus(status))
    
    setConfirmation({
      kind: 'job-status',
      title: `Advance job to ${navLabel(status)}`,
      description: `Confirm status transition of ticket ${job.job_no}.`,
      confirmLabel: 'Confirm Handoff',
      requiresNotes,
      isHandoff,
      job,
      status
    })
  }

  function closeConfirmation() {
    setConfirmation(null)
    setActionNotes('')
    setConfirmationValue('')
  }

  async function confirmAction() {
    if (!confirmation) return
    const { kind } = confirmation
    
    if (kind === 'job-status') {
        const { job, status } = confirmation
        await runTask(`job-${job.id}`, async () => {
          const data = await api(`/jobs/${job.id}/status`, {
            method: 'POST',
            body: JSON.stringify({ status, notes: actionNotes })
          })
        setJobs(current => current.map(j => j.id === data.data.id ? data.data : j))
        if (selectedJob && selectedJob.id === job.id) {
          setSelectedJob(data.data)
        }
      }, `Job advanced to ${navLabel(status)}.`)
    } else if (kind === 'purchase-receipt') {
      const { order } = confirmation
      await runTask(`purchase-receive-${order.id}`, async () => {
        const data = await api(`/purchase-orders/${order.id}/receive`, {
          method: 'POST',
          body: JSON.stringify({ notes: actionNotes })
        })
        setPurchaseOrders(current => current.map(p => p.id === data.data.id ? data.data : p))
        await loadAll()
      }, 'Stock received and inventory totals updated.')
    } else if (kind === 'staff-action') {
      const { member, action } = confirmation
      await runTask(`staff-${action}-${member.id}`, async () => {
        const path = action === 'reset-password' ? `/users/${member.id}/reset-password` : `/users/${member.id}`
        const method = action === 'reset-password' ? 'POST' : 'DELETE'
        const body = action === 'reset-password' ? JSON.stringify({ password: confirmationValue }) : undefined
        await api(path, { method, body })
        await loadAll()
      }, action === 'reset-password' ? 'Temporary password saved.' : 'Staff deactivated.')
    }
    
    closeConfirmation()
  }

  function fileNameFromDisposition(disposition, fallbackName) {
    if (!disposition) return fallbackName

    const utf8Match = disposition.match(/filename\*=UTF-8''([^;]+)/i)
    if (utf8Match?.[1]) {
      return decodeURIComponent(utf8Match[1])
    }

    const simpleMatch = disposition.match(/filename="?([^"]+)"?/i)
    return simpleMatch?.[1] || fallbackName
  }

  async function openAuthenticatedFile(path, { fallbackName = 'download', openInNewTab = false } = {}) {
    const previewWindow = openInNewTab ? window.open('', '_blank') : null

    try {
      const response = await fetch(`${API_BASE}${path}`, {
        headers: {
          ...authHeaders,
          Accept: '*/*',
        },
      })

      if (!response.ok) {
        const json = await response.clone().json().catch(() => ({}))
        throw new Error(json.message || 'Request failed')
      }

      const blob = await response.blob()
      const fileName = fileNameFromDisposition(
        response.headers.get('Content-Disposition'),
        fallbackName
      )
      const blobUrl = URL.createObjectURL(blob)

      if (openInNewTab) {
        if (previewWindow) {
          previewWindow.location.replace(blobUrl)
        } else {
          window.open(blobUrl, '_blank')
        }
      } else {
        const link = document.createElement('a')
        link.href = blobUrl
        link.download = fileName
        document.body.appendChild(link)
        link.click()
        link.remove()
      }

      window.setTimeout(() => URL.revokeObjectURL(blobUrl), 60000)
    } catch (error) {
      if (previewWindow && !previewWindow.closed) previewWindow.close()
      throw error
    }
  }

  function handleOpenPdf(path) {
    openAuthenticatedFile(path, { fallbackName: 'document.pdf', openInNewTab: true }).catch((error) => {
      notify(error.message || 'Unable to open document.', 'error')
    })
  }

  function handleCopyJobNumber(jobNo) {
    const value = String(jobNo || '').trim()
    if (!value) return
    navigator.clipboard.writeText(value).then(() => {
      notify(`Copied job number ${value}.`)
    }).catch(() => {
      notify('Manual copy required.', 'error')
    })
  }

  // Active view router dispatcher
  function renderActivePage() {
    switch (activePage) {
      case 'overview':
        return (
          <OverviewSection
            dashboard={dashboard}
            jobs={jobs}
            focusedJobs={jobs}
            notifications={notifications}
            unreadCount={unreadCount}
            departments={departments}
            invoices={invoices}
            customers={customers}
            staff={staff}
            machines={machines}
            schedules={machineSchedules}
            materials={materials}
            purchaseOrders={purchaseOrders}
            reorderSuggestions={reorderSuggestions}
            auditLogs={auditLogs}
            productionJobs={productionJobs}
            salesPipeline={salesPipeline}
            salesActivities={salesActivities}
            onEditSalesPipelineMove={(c, stage) => {
              setSalesPipelineMoveForm({ ...emptySalesPipelineMove, customer_id: String(c.id), target_stage: stage })
              setActivePage('sales-hub')
              window.location.hash = '#sales-hub'
            }}
            role={user}
            user={user}
            onOpen={handleOpenJob}
            onRefresh={loadAll}
            onMarkAll={() => runTask('notifications-read', () => api('/notifications/read-all').then(loadNotifications), 'All notifications cleared.')}
            onNavigate={(page) => {
              setActivePage(page)
              window.location.hash = `#${page}`
            }}
          />
        )
      case 'jobs':
        return (
          <JobSection
            id="jobs"
            title="Production Job Board"
            jobs={jobs}
            role={user}
            onMove={handleMoveJob}
            onOpen={handleOpenJob}
            onCopyJobNumber={handleCopyJobNumber}
            isBusy={isBusy}
          />
        )
      case 'design-jobs':
        return (
          <JobSection
            id="design-jobs"
            title="Design Queue Desk"
            jobs={jobs.filter((j) => ['in_design', 'awaiting_management_approval', 'awaiting_client_approval'].includes(j.overall_status))}
            role={user}
            onMove={handleMoveJob}
            onOpen={handleOpenJob}
            onCopyJobNumber={handleCopyJobNumber}
            isBusy={isBusy}
          />
        )
      case 'print-queue':
        return (
          <PrintQueueSection
            jobs={jobs.filter((j) => ['design_approved', 'in_printing', 'quality_check'].includes(j.overall_status))}
            role={user}
            onMove={handleMoveJob}
            onOpen={handleOpenJob}
            isBusy={isBusy}
          />
        )
      case 'finishing':
        return (
          <JobSection
            id="finishing"
            title="Branding & Finishing Queue"
            jobs={jobs.filter((j) => ['in_finishing', 'ready_for_delivery'].includes(j.overall_status))}
            role={user}
            onMove={handleMoveJob}
            onOpen={handleOpenJob}
            onCopyJobNumber={handleCopyJobNumber}
            isBusy={isBusy}
          />
        )
      case 'delivery':
        return (
          <JobSection
            id="delivery"
            title="Fulfillment & Dispatch Queue"
            jobs={jobs.filter((j) => ['ready_for_delivery', 'out_for_delivery', 'delivered'].includes(j.overall_status))}
            role={user}
            onMove={handleMoveJob}
            onOpen={handleOpenJob}
            onCopyJobNumber={handleCopyJobNumber}
            isBusy={isBusy}
          />
        )
      case 'assignments':
        return (
          <AssignmentsSection
            jobs={jobs.filter((j) => !j.assignments?.length && isActiveJob(j))}
            onOpen={handleOpenJob}
          />
        )
      case 'bottlenecks':
        return (
          <BottlenecksSection
            jobs={jobs.filter(isDelayedJob)}
            onOpen={handleOpenJob}
          />
        )
      case 'job-detail':
        return selectedJob ? (
          <JobDetail
            job={selectedJob}
            role={user}
            departments={departments}
            staff={staff}
            machines={machines}
            materials={materials}
            api={api}
            isMobile={isMobile}
            onCopyJobNumber={handleCopyJobNumber}
            onRefresh={async () => {
              const res = await api(`/jobs/${selectedJob.id}`)
              setSelectedJob(res.data)
              setJobs((curr) => curr.map((j) => j.id === res.data.id ? res.data : j))
            }}
            onOpenFile={(path, action, filename) => window.open(`${API_BASE}${path}?token=${token}`)}
            onClose={() => {
              setSelectedJob(null)
              setActivePage('jobs')
              window.location.hash = '#jobs'
            }}
          />
        ) : (
          <section className="panel"><span className="empty">No job ticket selected.</span></section>
        )
      case 'invoices':
        return (
          <InvoiceSection
            invoices={invoices}
            invoiceDrafts={invoiceDrafts}
            customers={customers}
            message={message}
            form={invoiceForm}
            setForm={setInvoiceForm}
            paymentForm={paymentForm}
            setPaymentForm={setPaymentForm}
            invoiceModal={invoiceModal}
            setInvoiceModal={setInvoiceModal}
            onNewInvoice={() => {
              setActiveInvoiceDraftId(null)
              setInvoiceForm(cloneInvoiceForm())
              setInvoiceModal('builder')
            }}
            onResetForm={() => {
              setActiveInvoiceDraftId(null)
              setInvoiceForm(cloneInvoiceForm())
            }}
            onSave={async (e) => {
              e.preventDefault()
              return runTask('invoice-form', async () => {
                const currentForm = invoiceForm
                const path = currentForm.id ? `/invoices/${currentForm.id}` : '/invoices'
                const method = currentForm.id ? 'PATCH' : 'POST'
                const data = await api(path, {
                  method,
                  body: JSON.stringify({
                    ...clean(currentForm),
                    status: currentForm.status === 'DRAFT' ? 'SENT' : currentForm.status,
                  })
                })
                setInvoices((curr) => currentForm.id ? curr.map(inv => inv.id === data.data.id ? data.data : inv) : [data.data, ...curr])
                if (activeInvoiceDraftId) {
                  persistInvoiceDrafts(invoiceDrafts.filter((draft) => draft.draft_id !== activeInvoiceDraftId))
                }
                setActiveInvoiceDraftId(null)
                setInvoiceForm(cloneInvoiceForm())
                await loadAll()
              }, 'Invoice saved.')
            }}
            onSaveDraft={async () => {
              return runTask('invoice-form', async () => {
                const draft = createInvoiceDraft(invoiceForm, activeInvoiceDraftId)
                const nextDrafts = activeInvoiceDraftId
                  ? invoiceDrafts.map((current) => current.draft_id === activeInvoiceDraftId ? draft : current)
                  : [draft, ...invoiceDrafts]
                persistInvoiceDrafts(nextDrafts)
                setActiveInvoiceDraftId(null)
                setInvoiceForm(cloneInvoiceForm())
              }, 'Invoice draft saved in this browser.')
            }}
            onEditDraft={(draft) => {
              setActiveInvoiceDraftId(draft.draft_id)
              setInvoiceForm(cloneInvoiceForm({ ...draft, id: null }))
              setInvoiceModal('builder')
            }}
            onDeleteDraft={(draft) => {
              if (!window.confirm('Delete this browser-only invoice draft?')) return
              return runTask(`invoice-draft-delete-${draft.draft_id}`, async () => {
                persistInvoiceDrafts(invoiceDrafts.filter((current) => current.draft_id !== draft.draft_id))
                if (activeInvoiceDraftId === draft.draft_id) {
                  setActiveInvoiceDraftId(null)
                  setInvoiceForm(cloneInvoiceForm())
                }
              }, 'Invoice draft deleted from this browser.')
            }}
            onEdit={(inv) => runTask(`invoice-edit-${inv.id}`, async () => {
              const data = await api(`/invoices/${inv.id}`)
              setActiveInvoiceDraftId(null)
              setInvoiceForm(invoiceToForm(data.data))
              setInvoiceModal('builder')
            })}
            onPayment={async (e) => {
              e.preventDefault()
              return runTask('payment-form', async () => {
                await api(`/invoices/${paymentForm.invoice_id}/payments`, {
                  method: 'POST',
                  body: JSON.stringify({
                    amount: Number(paymentForm.amount),
                    method: paymentForm.method,
                    reference: paymentForm.reference || undefined,
                    note: paymentForm.note || undefined
                  })
                })
                setPaymentForm({ invoice_id: '', amount: '', method: 'bank_transfer', reference: '', note: '' })
                await loadAll()
              }, 'Payment recorded.')
            }}
            onAddPayment={(invoice) => {
              setPaymentForm({
                invoice_id: String(invoice.id),
                amount: '',
                method: 'bank_transfer',
                reference: '',
                note: '',
              })
              setInvoiceModal('cash')
            }}
            onOpenPdf={handleOpenPdf}
            canRecordPayments={profile.canRecordPayments}
            isBusy={isBusy}
          />
        )
      case 'sales-hub':
        return (
          <SalesHub
            customers={customers}
            salesActivities={salesActivities}
            salesPipeline={salesPipeline}
            role={user}
            message={message}
            customerForm={customerForm}
            setCustomerForm={setCustomerForm}
            salesActivityForm={salesActivityForm}
            setSalesActivityForm={setSalesActivityForm}
            salesPipelineMoveForm={salesPipelineMoveForm}
            setSalesPipelineMoveForm={setSalesPipelineMoveForm}
            onSaveCustomer={saveCustomer}
            onSaveSalesActivity={saveSalesActivity}
            onSaveSalesPipelineMove={saveSalesPipelineMove}
            isBusy={isBusy}
            onOpen={handleOpenJob}
          />
        )
      case 'entry':
        return (
          <EntrySection
            customers={customers}
            invoices={invoices}
            message={message}
            customerForm={customerForm}
            setCustomerForm={setCustomerForm}
            jobForm={jobForm}
            setJobForm={setJobForm}
            jobArtworkForm={jobArtworkForm}
            setJobArtworkForm={setJobArtworkForm}
            canUploadArtworkFile={canUploadArtwork(user)}
            onSaveCustomer={saveCustomer}
            onCreateJob={createJob}
            busy={isBusy}
          />
        )
      case 'customers':
        return (
          <CustomersSection
            customers={customers}
            message={message}
            form={customerForm}
            setForm={setCustomerForm}
            onSubmit={saveCustomer}
            busy={isBusy('customer-form')}
          />
        )
      case 'reports':
        return (
          <ReportSection
            report={report}
            setReport={setReport}
            onLoad={loadReport}
            onExport={exportReport}
            isBusy={isBusy}
            machines={machines}
            departments={departments}
            machineForm={machineForm}
            setMachineForm={setMachineForm}
            onMachineSubmit={saveMachine}
            machineBusy={isBusy('machine-form')}
            auditLogs={auditLogs}
            message={message}
          />
        )
      case 'site-analytics':
        if (!userHasRole(user, ['superadmin', 'operations_manager', 'admin'])) {
          return <section className="panel"><h2>Access restricted</h2><p>Site visitation analytics is available to Super Admins, Admins, and Operations Managers only.</p></section>
        }
        return <SiteAnalyticsSection api={api} />
      case 'inventory':
        return (
          <InventorySection
            materials={materials}
            form={materialForm}
            setForm={setMaterialForm}
            onSubmit={saveMaterial}
            onReorder={(item) => {
              setPurchaseForm({ ...emptyPurchase, material_stock_id: String(item.id) })
              setActivePage('purchasing')
              window.location.hash = '#purchasing'
            }}
            busy={isBusy('material-form')}
            message={message}
          />
        )
      case 'machines':
        return (
          <MachinesSection
            machines={machines}
            departments={departments}
            machineForm={machineForm}
            setMachineForm={setMachineForm}
            onSubmit={saveMachine}
            message={message}
          />
        )
      case 'capacity':
        return (
          <CapacitySection
            schedules={machineSchedules}
            machines={machines}
            jobs={jobs}
            scheduleForm={scheduleForm}
            setScheduleForm={setScheduleForm}
            onScheduleSubmit={saveSchedule}
            scheduleBusy={isBusy('schedule-form')}
            message={message}
          />
        )
      case 'departments':
        return (
          <DepartmentsSection
            departments={departments}
            form={departmentForm}
            setForm={setDepartmentForm}
            onSubmit={saveDepartment}
            canManageDepartments={userHasRole(user, 'superadmin')}
            isBusy={isBusy}
            message={message}
          />
        )
      case 'audit':
        return (
          <AuditSection auditLogs={auditLogs} />
        )
      case 'purchasing':
        return (
          <PurchasingSection
            orders={purchaseOrders}
            suggestions={reorderSuggestions}
            materials={materials}
            form={purchaseForm}
            setForm={setPurchaseForm}
            onSubmit={savePurchase}
            onAccept={acceptPurchaseOrder}
            onReceive={requestPurchaseReceipt}
            busy={isBusy('purchase-form')}
            isReceiving={isBusy}
            message={message}
          />
        )
      case 'staff':
        return (
          <StaffSection
            staff={staff}
            currentUser={user}
            roles={roles}
            departments={departments}
            form={staffForm}
            setForm={setStaffForm}
            onSubmit={saveStaff}
            onAdjustSalary={adjustStaffSalary}
            onUpdateRoles={updateStaffRoles}
            onDeleteStaff={(m) => requestStaffAction(m, 'delete')}
            onResetPassword={(m) => requestStaffAction(m, 'reset-password')}
            canCreateStaff={userHasRole(user, 'superadmin')}
            canManageSalary={userHasRole(user, ['superadmin', 'admin'])}
            canManageAccounts={userHasRole(user, 'superadmin')}
            isBusy={isBusy}
            message={message}
          />
        )
      case 'webmail':
        return (
          <WebmailSection
            accounts={webmailAccounts}
            meta={webmailMeta}
            currentUser={user}
            onSaveAccount={saveWebmailAccount}
            onSavePassword={saveWebmailPassword}
            onDeleteAccount={deleteWebmailAccount}
            isBusy={isBusy}
            message={message}
          />
        )
      case 'remote-workers':
        if (!userHasRole(user, ['superadmin', 'operations_manager', 'admin'])) {
          return <section className="panel"><h2>Access restricted</h2><p>Remote worker management is available to Super Admins, Admins, and Operations Managers only.</p></section>
        }
        return (
          <RemoteWorkersSection
            workers={remoteWorkers}
            meta={remoteWorkerMeta}
            onSave={saveRemoteWorker}
            onDeactivate={deactivateRemoteWorker}
            onViewCode={viewRemoteWorkerCode}
            onHistory={fetchRemoteWorkerHistory}
            isBusy={isBusy}
          />
        )
      default:
        return (
          <section className="role-hero panel">
            <h2>{profile.title}</h2>
            <p>{profile.description}</p>
          </section>
        )
    }
  }

  if (activePage === 'remote-clock-in') {
    return <RemoteClockIn apiBase={API_BASE} />
  }

  if (!token) {
    const loginBusy = isBusy('login')
    return (
      <main className="login-shell">
        <form className="login-panel animated-scale-up glass-panel" onSubmit={handleLogin} aria-busy={loginBusy}>
          <img className="brand-logo login-logo" src="/dutrun-logo.webp" alt="Dutrun" />
          <h1>Dutrun Operations</h1>
          <p className="login-sub">Premium administrative portal for workflow tracking, invoices, and sales.</p>
          
          <label className="field">
            <span>Email address</span>
            <input type="email" autoComplete="email" required placeholder="name@company.com" value={login.email} onChange={(event) => setLogin({ ...login, email: event.target.value })} />
          </label>
          
          <label className="field password-field-wrapper">
            <span>Password</span>
            <div className="relative-input-container">
              <input 
                type={showPassword ? 'text' : 'password'} 
                autoComplete="current-password" 
                required 
                placeholder="••••••••" 
                value={login.password} 
                onChange={(event) => setLogin({ ...login, password: event.target.value })} 
              />
              <button 
                type="button" 
                className="password-toggle-eye" 
                onClick={() => setShowPassword(!showPassword)}
                title={showPassword ? 'Hide password' : 'Show password'}
              >
                {showPassword ? <EyeOff size={16} /> : <Eye size={16} />}
              </button>
            </div>
          </label>

          <div className="login-options-row">
            <label className="check-label remember-me-check">
              <input type="checkbox" checked={rememberMe} onChange={(event) => setRememberMe(event.target.checked)} />
              <span>Remember me</span>
            </label>
            <button 
              type="button" 
              className="forgot-password-link"
              onClick={() => notify('Please contact your Operations Manager or System Administrator to reset your credentials.', 'info')}
            >
              Forgot password?
            </button>
          </div>

          <button className="primary-action login-submit-btn" type="submit" disabled={loginBusy}>
            {loginBusy ? (
              <span className="btn-spinner-layout">
                <RefreshCw size={14} className="spin" /> Signing in…
              </span>
            ) : 'Sign In'}
          </button>
          
          <Notice message={message} />
        </form>
      </main>
    )
  }

  const userRoles = roleList(user)
  const currentRoleLabel = userRoles.length > 1 ? `${roleLabel(userRoles[0])} +${userRoles.length - 1}` : roleLabel(user)
  const PageIcon = navIcons[activePage] || Briefcase
  const activeJobCount = jobs.filter(isActiveJob).length
  const currentPrimaryRole = primaryRole(user)
  const sidebarSummary = (() => {
    if (currentPrimaryRole === 'sales_rep') {
      return {
        value: salesPipeline?.summary?.totals?.total_accounts ?? customers.length,
        label: 'accounts',
      }
    }

    if (currentPrimaryRole === 'accountant') {
      return {
        value: invoices.filter((invoice) => Number(invoice.balance) > 0).length,
        label: 'open invoices',
      }
    }

    if (currentPrimaryRole === 'delivery_staff') {
      return {
        value: jobs.filter((job) => ['ready_for_delivery', 'out_for_delivery'].includes(job.overall_status)).length,
        label: 'deliveries',
      }
    }

    if (currentPrimaryRole === 'print_operator') {
      return {
        value: jobs.filter((job) => ['design_approved', 'in_printing', 'quality_check'].includes(job.overall_status)).length,
        label: 'print jobs',
      }
    }

    if (currentPrimaryRole === 'designer') {
      return {
        value: jobs.filter((job) => ['in_design', 'awaiting_management_approval', 'awaiting_client_approval'].includes(job.overall_status)).length,
        label: 'design jobs',
      }
    }

    if (currentPrimaryRole === 'branding_staff') {
      return {
        value: jobs.filter((job) => ['in_finishing', 'ready_for_delivery'].includes(job.overall_status)).length,
        label: 'finishing jobs',
      }
    }

    return {
      value: activeJobCount,
      label: 'active jobs',
    }
  })()

  return (
    <main className="app-shell">
      <aside className={`sidebar ${mobileMenuOpen ? 'menu-open' : ''}`}>
        <button className="sidebar-close" type="button" aria-label="Close menu" onClick={() => setMobileMenuOpen(false)}>
          <X size={20} />
        </button>
        <div className="brand">
          <img className="brand-logo sidebar-logo" src="/dutrun-logo.webp" alt="Dutrun" />
          <div><strong>Dutrun</strong><span>{currentRoleLabel}</span></div>
        </div>
        <div className="sidebar-summary">
          <strong>{sidebarSummary.value}</strong>
          <span>{sidebarSummary.label}</span>
        </div>
        <nav>
          {profile.nav.map((item) => {
            const Icon = navIcons[item] || Briefcase
            return (
              <a 
                className={activePage === item ? 'active' : ''} 
                aria-current={activePage === item ? 'page' : undefined} 
                href={`#${item}`} 
                key={item} 
                onClick={(e) => { e.preventDefault(); handlePageSwitch(item); setMobileMenuOpen(false); }}
              >
                <span className="nav-item-link-content">
                  <Icon size={18} className="nav-link-icon" />
                  <span>{navLabel(item)}</span>
                </span>
                {item === 'notifications' && unreadCount ? <strong>{unreadCount}</strong> : null}
              </a>
            )
          })}
        </nav>
      </aside>

      {mobileMenuOpen && isMobile ? <div className="sidebar-overlay" onClick={() => setMobileMenuOpen(false)} /> : null}

      <section className="workspace">
        <header className={`topbar ${mobileTopbarActionsOpen ? 'mobile-actions-open' : ''}`}>
          <button className="menu-toggle-button" type="button" aria-label="Open menu" onClick={() => setMobileMenuOpen(true)}>
            <Menu size={24} />
          </button>
          <div className="topbar-title-section">
            <span className="eyebrow">{profile.title}</span>
            <div className="title-row-icon">
              {PageIcon && <PageIcon size={26} className="topbar-icon" />}
              <h1>{navLabel(activePage)}</h1>
            </div>
            
            {/* Contextual Breadcrumbs */}
            <div className="topbar-breadcrumbs">
              <span onClick={() => handlePageSwitch('overview')}>Home</span>
              <span className="sep">/</span>
              <span className={!selectedJob ? 'active' : ''} onClick={() => handlePageSwitch(activePage)}>{navLabel(activePage)}</span>
              {selectedJob && activePage === 'job-detail' && (
                <>
                  <span className="sep">/</span>
                  <span className="active">{selectedJob.job_no}</span>
                </>
              )}
            </div>
          </div>

          <button
            className="topbar-utility-toggle"
            type="button"
            aria-label={mobileTopbarActionsOpen ? 'Hide top bar actions' : 'Show top bar actions'}
            aria-controls="topbar-actions"
            aria-expanded={mobileTopbarActionsOpen}
            onClick={() => setMobileTopbarActionsOpen((open) => !open)}
          >
            {mobileTopbarActionsOpen ? <EyeOff size={18} /> : <Eye size={18} />}
          </button>
          
          <div className="topbar-actions" id="topbar-actions">
            {/* Search Trigger */}
            <button 
              className="ghost search-trigger-btn" 
              type="button" 
              title="Search and commands (⌘K or /)"
              onClick={() => {
                setSearchPaletteOpen(true)
                setPaletteQuery('')
                setMobileTopbarActionsOpen(false)
              }}
            >
              <Search size={14} />
              <span>Search...</span>
              <kbd className="kbd-shortcut-label">⌘K</kbd>
            </button>

            {/* Dark Mode toggle */}
            <button 
              className="ghost icon-only-btn" 
              type="button" 
              title={darkMode ? 'Switch to Light Mode' : 'Switch to Dark Mode'}
              onClick={() => {
                setDarkMode(!darkMode)
                setMobileTopbarActionsOpen(false)
              }}
            >
              {darkMode ? <Sun size={17} /> : <Moon size={17} />}
            </button>

            {/* Notification Bell Dropdown */}
            <div className="notif-dropdown-wrapper">
              <button 
                className={`ghost icon-only-btn bell-btn ${unreadCount ? 'has-unread' : ''}`} 
                type="button" 
                title="Notifications"
                onClick={() => setNotifDropdownOpen(!notifDropdownOpen)}
              >
                <Bell size={17} />
                {unreadCount ? <span className="bell-badge-pulse">{unreadCount}</span> : null}
              </button>
              
              {notifDropdownOpen && (
                <>
                  <div className="dropdown-overlay-close-helper" onClick={() => setNotifDropdownOpen(false)} />
                  <div className="notif-dropdown-pane animated-scale-up">
                    <div className="notif-pane-header">
                      <strong>Alerts & Notifications</strong>
                      <button 
                        type="button" 
                        className="text-btn" 
                        onClick={() => runTask('notifications-read', () => api('/notifications/read-all').then(loadNotifications), 'All notifications cleared.')}
                      >
                        Mark all read
                      </button>
                    </div>
                    <div className="notif-pane-list">
                      {notifications.slice(0, 5).map((n) => (
                        <div 
                          className={`notif-pane-row ${!n.read_at ? 'unread' : ''}`} 
                          key={n.id} 
                          onClick={() => {
                            setNotifDropdownOpen(false);
                            if (n.job_ticket) handleOpenJob(n.job_ticket);
                          }}
                        >
                          <strong>{n.title}</strong>
                          <p>{n.body || n.job_ticket?.title || 'Job ticket update alert.'}</p>
                          <small>{formatDate(n.created_at)}</small>
                        </div>
                      ))}
                      {!notifications.length && <span className="empty-notif">All caught up! No recent alerts.</span>}
                    </div>
                    <div className="notif-pane-footer">
                      <button 
                        type="button" 
                        onClick={() => {
                          setNotifDropdownOpen(false);
                          setActivePage('overview');
                          window.location.hash = '#overview';
                        }}
                      >
                        View all alerts
                      </button>
                    </div>
                  </div>
                </>
              )}
            </div>

            <button 
              className="ghost refresh-btn" 
              type="button" 
              aria-label={isBusy('refresh') ? 'Refreshing live data' : 'Refresh live data'}
              disabled={isBusy('refresh')} 
              onClick={() => {
                setMobileTopbarActionsOpen(false)
                runTask('refresh', loadAll, 'Live data refreshed.')
              }}
            >
              <RefreshCw size={14} className={isBusy('refresh') ? 'spin' : ''} /> 
              <span>{isBusy('refresh') ? 'Refreshing…' : 'Refresh'}</span>
            </button>
            
            {/* User Dropdown Menu (Avatar-based) */}
            <div className="user-dropdown-wrapper">
              <button 
                className="user-profile-avatar-btn" 
                type="button" 
                onClick={() => setUserMenuOpen(!userMenuOpen)}
                title="User profile settings"
              >
                <span className="user-avatar-initials">
                  {String(user?.name || 'U').charAt(0).toUpperCase()}
                </span>
              </button>
              
              {userMenuOpen && (
                <>
                  <div className="dropdown-overlay-close-helper" onClick={() => setUserMenuOpen(false)} />
                  <div className="user-dropdown-pane animated-scale-up">
                    <div className="user-pane-header">
                      <strong>{user?.name || 'Administrator'}</strong>
                      <span>{user?.email || 'admin@dutrun.com'}</span>
                      <span className="badge">{currentRoleLabel}</span>
                    </div>
                    <div className="user-pane-links">
                      <button type="button" onClick={() => { setUserMenuOpen(false); handlePageSwitch('staff'); }}>
                        <User size={13} className="inline-icon" /> Account Profile
                      </button>
                      <button type="button" onClick={() => { setUserMenuOpen(false); setShowShortcutGuide(true); }}>
                        <HelpCircle size={13} className="inline-icon" /> Keyboard Shortcuts
                      </button>
                      <button type="button" onClick={() => { setUserMenuOpen(false); setDarkMode(!darkMode); }}>
                        {darkMode ? <Sun size={13} className="inline-icon" /> : <Moon size={13} className="inline-icon" />} Toggle Theme
                      </button>
                    </div>
                    <div className="user-pane-footer">
                      <button className="logout-action-btn" type="button" onClick={() => { setUserMenuOpen(false); handleLogout(); }}>
                        <LogOut size={13} className="inline-icon" /> Logout Session
                      </button>
                    </div>
                  </div>
                </>
              )}
            </div>

          </div>
        </header>

        <Notice message={message} />
        
        {confirmation && (
          <ConfirmActionModal 
            confirmation={confirmation} 
            notes={actionNotes} 
            setNotes={setActionNotes} 
            value={confirmationValue} 
            setValue={setConfirmationValue} 
            onCancel={closeConfirmation} 
            onConfirm={confirmAction} 
            busy={
              confirmation.kind === 'job-status' 
                ? isBusy(`job-${confirmation.job.id}`) 
                : confirmation.kind === 'purchase-receipt' 
                  ? isBusy(`purchase-receive-${confirmation.order.id}`) 
                  : isBusy(`staff-${confirmation.action}-${confirmation.member.id}`)
            } 
          />
        )}

        {/* Page Surface with Skeleton Loader support */}
        <section className="page-surface">
          {appLoading ? (
            <div className="skeleton-page-container animated-fade-in">
              <div className="skeleton-header-strip">
                <div className="skeleton-block header-title" />
                <div className="skeleton-block header-action" />
              </div>
              <div className="skeleton-cards-grid">
                <div className="skeleton-card-block pulse-animation" />
                <div className="skeleton-card-block pulse-animation" />
                <div className="skeleton-card-block pulse-animation" />
              </div>
              <div className="skeleton-table-block pulse-animation">
                <div className="skeleton-table-row" />
                <div className="skeleton-table-row" />
                <div className="skeleton-table-row" />
              </div>
            </div>
          ) : (
            renderActivePage()
          )}
        </section>

        {/* Global Command Search Palette Dialog */}
        {searchPaletteOpen && typeof document !== 'undefined' ? createPortal(
          <div className="hub-modal-backdrop search-palette-backdrop" role="presentation" onMouseDown={() => setSearchPaletteOpen(false)}>
            <section className="search-palette-dialog animated-scale-up" role="dialog" aria-modal="true" onMouseDown={(e) => e.stopPropagation()}>
              <div className="search-palette-input-wrapper">
                <Search size={18} className="palette-search-icon" />
                <input 
                  autoFocus 
                  placeholder="Search jobs, invoices, customers or type pages..." 
                  value={paletteQuery} 
                  onChange={(e) => setPaletteQuery(e.target.value)} 
                />
                <button type="button" className="palette-close-btn" onClick={() => setSearchPaletteOpen(false)}>Esc</button>
              </div>
              
              <div className="search-palette-results">
                {(() => {
                  const q = paletteQuery.trim().toLowerCase()
                  
                  // Filter jobs
                  const matchJobs = q ? jobs.filter(j => 
                    String(j.job_no || '').toLowerCase().includes(q) || 
                    String(j.title || '').toLowerCase().includes(q)
                  ).slice(0, 5) : []

                  // Filter invoices
                  const matchInvoices = q ? invoices.filter(i => 
                    String(i.invoice_no || '').toLowerCase().includes(q)
                  ).slice(0, 5) : []

                  // Filter navigation pages
                  const matchPages = q ? profile.nav.filter(item => 
                    navLabel(item).toLowerCase().includes(q)
                  ) : profile.nav

                  if (!q && matchPages.length === 0) {
                    return <span className="empty-palette-label">Type to search Dutrun operations system...</span>
                  }

                  return (
                    <div className="palette-results-list">
                      {matchJobs.length > 0 && (
                        <div className="palette-section">
                          <span className="palette-section-title">Job Tickets</span>
                          {matchJobs.map(j => (
                            <div key={j.id} className="palette-result-item" onClick={() => {
                              setSearchPaletteOpen(false);
                              handleOpenJob(j);
                            }}>
                              <Briefcase size={14} />
                              <div>
                                <strong>{j.job_no}</strong>
                                <span>{j.title}</span>
                              </div>
                            </div>
                          ))}
                        </div>
                      )}

                      {matchInvoices.length > 0 && (
                        <div className="palette-section">
                          <span className="palette-section-title">Invoices</span>
                          {matchInvoices.map(i => (
                            <div key={i.id} className="palette-result-item" onClick={() => {
                              setSearchPaletteOpen(false);
                              setActivePage('invoices');
                              window.location.hash = '#invoices';
                            }}>
                              <FileText size={14} />
                              <div>
                                <strong>{i.invoice_no}</strong>
                                <span>Status: {i.status}</span>
                              </div>
                            </div>
                          ))}
                        </div>
                      )}

                      <div className="palette-section">
                        <span className="palette-section-title">Navigation Quick Links</span>
                        <div className="palette-grid-links">
                          {matchPages.map(page => {
                            const Icon = navIcons[page] || Briefcase
                            return (
                              <div key={page} className="palette-result-item link-item" onClick={() => {
                                setSearchPaletteOpen(false);
                                handlePageSwitch(page);
                              }}>
                                <Icon size={14} />
                                <strong>{navLabel(page)}</strong>
                              </div>
                            )
                          })}
                        </div>
                      </div>
                    </div>
                  )
                })()}
              </div>
            </section>
          </div>,
          document.body,
        ) : null}

        {/* Keyboard Shortcuts Help Guide Modal */}
        {showShortcutGuide && typeof document !== 'undefined' ? createPortal(
          <div className="hub-modal-backdrop" role="presentation" onMouseDown={() => setShowShortcutGuide(false)}>
            <section className="hub-modal shortcut-guide-modal animated-scale-up" role="dialog" aria-modal="true" onMouseDown={(e) => e.stopPropagation()}>
              <button className="hub-modal-close" onClick={() => setShowShortcutGuide(false)}>×</button>
              <div className="hub-modal-head">
                <span className="eyebrow">Interactive Help Guide</span>
                <h2>Dutrun Operations Keyboard Shortcuts</h2>
              </div>
              <div className="hub-modal-body modal-form">
                <div className="shortcut-guide-grid">
                  <div className="shortcut-row">
                    <kbd className="kbd-shortcut-label">⌘K</kbd> or <kbd className="kbd-shortcut-label">Ctrl+K</kbd>
                    <span>Toggle Search & Commands Palette</span>
                  </div>
                  <div className="shortcut-row">
                    <kbd className="kbd-shortcut-label">/</kbd>
                    <span>Focus command palette search instantly</span>
                  </div>
                  <div className="shortcut-row">
                    <kbd className="kbd-shortcut-label">?</kbd>
                    <span>Open this Keyboard Shortcuts Guide</span>
                  </div>
                  <div className="shortcut-row">
                    <kbd className="kbd-shortcut-label">Esc</kbd>
                    <span>Close any modal or dialog overlay</span>
                  </div>
                </div>
                <div className="form-section onboarding-note">
                  <h4>💡 Pro Tip for Power Users</h4>
                  <p>Type `/` to immediately jump into navigation links, search jobs, or inspect invoices without using your mouse!</p>
                </div>
              </div>
            </section>
          </div>,
          document.body,
        ) : null}

        {/* Mobile Bottom Navigation Bar (Checklist compliance) */}
        <nav className="mobile-bottom-navbar">
          {profile.nav.slice(0, 5).map((item) => {
            const Icon = navIcons[item] || Briefcase
            return (
              <button 
                key={item}
                className={`mobile-nav-btn ${activePage === item ? 'active' : ''}`}
                onClick={() => handlePageSwitch(item)}
              >
                <Icon size={20} />
                <span>{navLabel(item).split(' ')[0]}</span>
              </button>
            )
          })}
        </nav>

      </section>
    </main>
  )
}

function ConfirmActionModal({ confirmation, notes, setNotes, value, setValue, onCancel, onConfirm, busy }) {
  const cancelButtonRef = useRef(null)
  const onCancelRef = useRef(onCancel)

  useEffect(() => {
    onCancelRef.current = onCancel
  }, [onCancel])

  useEffect(() => {
    cancelButtonRef.current?.focus()
    function handleKeydown(event) {
      if (event.key === 'Escape' && !busy) onCancelRef.current()
      if (event.key !== 'Tab') return
      const dialog = cancelButtonRef.current?.closest('[role="dialog"]')
      const focusable = dialog ? [...dialog.querySelectorAll('button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), a[href]')] : []
      if (!focusable.length) return
      const first = focusable[0]
      const last = focusable[focusable.length - 1]
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
      }
    }
    window.addEventListener('keydown', handleKeydown)
    return () => window.removeEventListener('keydown', handleKeydown)
  }, [busy])

  if (typeof document === 'undefined') return null

  return createPortal(
    <div className="confirm-backdrop" onMouseDown={busy ? undefined : onCancel}>
      <section className="confirm-dialog animated-scale-up" role="dialog" aria-modal="true" aria-labelledby="confirm-action-title" aria-describedby="confirm-action-description" onMouseDown={(event) => event.stopPropagation()}>
        <span className="eyebrow">Confirm operational action</span>
        <h2 id="confirm-action-title">{confirmation.title}</h2>
        <p id="confirm-action-description">{confirmation.description}</p>
        {confirmation.isHandoff ? (
          <div className="handoff-checklist" aria-label="Handoff checklist">
            <strong>Before you hand this off</strong>
            <span className={confirmation.job.assignments?.length ? 'checked' : ''}>{confirmation.job.assignments?.length ? 'Assigned owner or department recorded' : 'Assign an owner or department from job detail'}</span>
            <span className={(confirmation.job.files || []).length ? 'checked' : ''}>{(confirmation.job.files || []).length ? 'Relevant files are attached' : 'Check whether the next team needs files or proof'}</span>
            <span className={confirmation.job.deadline_at ? 'checked' : ''}>{confirmation.job.deadline_at ? `Deadline: ${jobDeadlineLabel(confirmation.job)}` : 'Add a deadline if timing matters'}</span>
          </div>
        ) : null}
        {confirmation.kind === 'job-status' ? (
          <label className="field">
            <span>{confirmation.requiresNotes ? 'Reason for this change' : confirmation.isHandoff ? 'Handoff note (recommended)' : 'Handoff note (optional)'}</span>
            <textarea required={confirmation.requiresNotes} placeholder={confirmation.requiresNotes ? 'Explain why this job is being cancelled' : 'Add context for the next team'} value={notes} onChange={(event) => setNotes(event.target.value)} />
          </label>
        ) : null}
        {confirmation.kind === 'staff-action' && confirmation.requiresValue ? (
          <label className="field">
            <span>{confirmation.inputLabel || 'Password'}</span>
            <input required={confirmation.requiresValue} type={confirmation.inputType || 'text'} placeholder="Enter temporary password" value={value} onChange={(event) => setValue(event.target.value)} />
          </label>
        ) : null}
        <div className="actions confirm-actions">
          <button ref={cancelButtonRef} className="ghost" type="button" disabled={busy} onClick={onCancel}>Go back</button>
          <button className="danger-action" type="button" disabled={busy || (confirmation.requiresNotes && !notes.trim()) || (confirmation.kind === 'staff-action' && confirmation.requiresValue && !value.trim())} onClick={onConfirm}>{busy ? 'Saving…' : confirmation.confirmLabel}</button>
        </div>
      </section>
    </div>,
    document.body,
  )
}

export default App
