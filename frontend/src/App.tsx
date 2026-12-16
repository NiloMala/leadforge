import {lazy,Suspense,useEffect,useState} from 'react'
import {Link,Navigate,NavLink,Route,Routes,useLocation,useNavigate,useParams} from 'react-router-dom'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {Menu,Search,Sun,Moon,Wallet,FileText,ClipboardList,BarChart3,Handshake} from 'lucide-react'
import {api,getSession,setSession,ws} from './lib/api'
import {modules,engineIcons} from './lib/modules'
import type {Session,Workspace} from './lib/types'
import {ErrorState,Skeleton,useApiError} from './components/ui'
import {UserMenu} from './components/UserMenu'
import {Wordmark} from './features/public/Logo'
import {Login} from './features/auth/Login'
import {ChangePasswordPage} from './features/auth/ChangePasswordPage'
import {DashboardPage} from './features/dashboard/DashboardPage'
import {CatalogPage} from './features/catalog/CatalogPage'
import {RadarPage} from './features/radar/RadarPage'
import {SearchesPage} from './features/radar/SearchesPage'
import {IntelligencePage} from './features/intelligence/IntelligencePage'
import {WhoOpenedPage} from './features/engagement/WhoOpenedPage'
import {IntegrationsPage} from './features/integrations/IntegrationsPage'
import {CrmPage} from './features/crm/CrmPage'
import {TasksPage} from './features/crm/TasksPage'
import {CreditsPage} from './features/credits/CreditsPage'
import {AuditPage} from './features/audit/AuditPage'

const LandingPage=lazy(()=>import('./features/public/LandingPage'))
const AdminPage=lazy(()=>import('./features/admin/AdminPage'))
const SitesPage=lazy(()=>import('./features/sites/SitesPage'))
const ProposalsPage=lazy(()=>import('./features/sales/ProposalsPage'))
const OrdersPage=lazy(()=>import('./features/sales/OrdersPage'))
const ReportsPage=lazy(()=>import('./features/sales/ReportsPage'))
const PublicProposalPage=lazy(()=>import('./features/public/PublicProposalPage'))
const PartnersPage=lazy(()=>import('./features/partners/PartnersPage'))
function SitesRoute(props:{slug:string;workspace:Workspace}){return <Suspense fallback={<Skeleton/>}><SitesPage {...props}/></Suspense>}
function ProposalsRoute(props:{slug:string;workspace:Workspace}){return <Suspense fallback={<Skeleton/>}><ProposalsPage {...props}/></Suspense>}
function OrdersRoute(props:{slug:string;workspace:Workspace}){return <Suspense fallback={<Skeleton/>}><OrdersPage {...props}/></Suspense>}
function ReportsRoute(props:{slug:string;workspace:Workspace}){return <Suspense fallback={<Skeleton/>}><ReportsPage {...props}/></Suspense>}
function PartnersRoute(props:{slug:string;workspace:Workspace}){return <Suspense fallback={<Skeleton/>}><PartnersPage {...props}/></Suspense>}
const workspaceModules=[...modules,{id:'proposals',engine:'Produção',label:'Propostas',permission:'proposals.view',route:'proposals',icon:FileText},{id:'orders',engine:'Produção',label:'Pedidos',permission:'orders.view',route:'orders',icon:ClipboardList},{id:'reports',engine:'Visão geral',label:'Relatórios',permission:'reports.view',route:'reports',icon:BarChart3},{id:'partners',engine:'Produção',label:'Parceiros',permission:'partners.view',route:'partners',icon:Handshake}]
const pageByRoute:Record<string,React.ComponentType<{slug:string;workspace:Workspace}>>={dashboard:DashboardPage,radar:RadarPage,searches:SearchesPage,intelligence:IntelligencePage,engagement:WhoOpenedPage,crm:CrmPage,tasks:TasksPage,catalog:CatalogPage,sites:SitesRoute,proposals:ProposalsRoute,orders:OrdersRoute,reports:ReportsRoute,partners:PartnersRoute,credits:CreditsPage,integrations:IntegrationsPage,audit:AuditPage}

function WorkspaceApp(){
  const {slug=''}=useParams()
  const navigate=useNavigate(),location=useLocation(),queryClient=useQueryClient(),onError=useApiError()
  const [session,setState]=useState<Session|null>(getSession())
  const [search,setSearch]=useState('')
  const [theme,setTheme]=useState<'dark'|'light'>((sessionStorage.getItem('leadforge.theme') as 'dark'|'light')||'dark')
  const [menu,setMenu]=useState(false)
  useEffect(()=>{const fn=()=>setState(getSession());window.addEventListener('leadforge:session',fn);return()=>window.removeEventListener('leadforge:session',fn)},[])
  useEffect(()=>{document.documentElement.dataset.theme=theme;sessionStorage.setItem('leadforge.theme',theme)},[theme])
  useEffect(()=>{const fn=(e:KeyboardEvent)=>{if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){e.preventDefault();document.getElementById('global-search')?.focus()}};window.addEventListener('keydown',fn);return()=>window.removeEventListener('keydown',fn)},[])
  const me=useQuery({queryKey:['me',session?.token],queryFn:()=>api<Pick<Session,'user'|'workspaces'>>('/me'),enabled:!!session})
  useEffect(()=>{const current=getSession();if(me.data&&current){const next={...current,...me.data};if(JSON.stringify(next)!==JSON.stringify(current))setSession(next)}},[me.data])
  const workspace=(me.data?.workspaces||session?.workspaces||[]).find(w=>w.slug===slug)
  const credits=useQuery({queryKey:['top-credits',slug],queryFn:()=>api<{available:number}>(ws(slug,'/credits')),enabled:!!workspace?.permissions.includes('credits.view'),refetchInterval:30_000})
  if(!session)return <Navigate to="/login" replace/>
  if(me.isLoading)return <div className="content"><Skeleton/></div>
  if(me.isError)return <div className="content"><ErrorState error={me.error} retry={()=>me.refetch()}/></div>
  if(!workspace)return <div className="content"><ErrorState error={new Error('Workspace não encontrado ou sem acesso.')}/><button className="btn" onClick={()=>navigate('/')}>Voltar</button></div>
  const segment=location.pathname.split('/')[2]||'dashboard'
  const module=workspaceModules.find(m=>m.route===segment)
  if((module&&!workspace.permissions.includes(module.permission))||(segment==='searches'&&!workspace.permissions.includes('companies.view')))return <div className="content"><ErrorState error={new Error('Você não tem permissão para acessar este módulo.')}/></div>
  const Page=pageByRoute[segment]
  const logout=async()=>{try{await api('/auth/logout',{method:'POST'})}catch(e){onError(e)}finally{setSession(null);queryClient.clear();navigate('/login')}}
  const groups=['Visão geral','Prospecção','Produção','Administração']
  return <div className="app-shell"><aside className="sidebar"><div className="mobile-nav"><input type="checkbox" checked={menu} onChange={e=>setMenu(e.target.checked)} aria-label="Abrir navegação"/><Menu size={19}/><div className="logo"><Wordmark size={22}/></div></div><div className="logo logo-full"><Wordmark size={26}/><small>Prospecção • Soluções • Vendas</small></div><nav aria-label="Navegação principal">{groups.map(group=>{const items=workspaceModules.filter(m=>m.engine===group&&workspace.permissions.includes(m.permission));if(!items.length)return null;const Icon=engineIcons[group as keyof typeof engineIcons];return <div key={group} style={{marginBottom:18}}><div className="nav-group">{Icon&&<Icon size={13} style={{display:'inline',marginRight:6}}/>}{group}</div>{items.map(m=><NavLink key={m.id} className={({isActive})=>`nav-link ${isActive?'active':''}`} onClick={()=>setMenu(false)} to={`/${slug}/${m.route}`}><m.icon size={18}/>{m.label}</NavLink>)}{group==='Prospecção'&&workspace.permissions.includes('companies.view')&&<NavLink className={({isActive})=>`nav-link ${isActive?'active':''}`} to={`/${slug}/searches`} onClick={()=>setMenu(false)}><Search size={18}/>Pesquisas</NavLink>}</div>})}</nav></aside><div className="main-area">{workspace.is_demo&&<div className="demo-banner">Dados fictícios de demonstração</div>}<header className="topbar">{workspace.permissions.includes('companies.view')&&<form className="topbar-search" onSubmit={e=>{e.preventDefault();navigate(`/${slug}/radar?q=${encodeURIComponent(search)}`)}}><Search size={17}/><input id="global-search" value={search} onChange={e=>setSearch(e.target.value)} placeholder="Buscar empresas…" aria-label="Buscar empresas"/><kbd className="kbd-hint" aria-hidden="true">Ctrl + K</kbd><button className="btn btn-sm" type="submit">Buscar</button></form>}<div className="topbar-right"><select className="select workspace-select" aria-label="Workspace" value={slug} onChange={e=>navigate(`/${e.target.value}/dashboard`)}>{(me.data?.workspaces||session.workspaces).map(w=><option key={w.slug} value={w.slug}>{w.name}</option>)}</select>{workspace.permissions.includes('credits.view')&&<NavLink to={`/${slug}/credits`} className="row subtle" title="Créditos disponíveis"><Wallet size={17}/>{credits.data?.available??'—'}</NavLink>}<button className="btn btn-sm theme-toggle" onClick={()=>setTheme(theme==='dark'?'light':'dark')} aria-label="Alternar tema">{theme==='dark'?<Sun size={17}/>:<Moon size={17}/>}</button><UserMenu name={session.user.name} role={workspace.role} isSuperadmin={Boolean(me.data?.user.is_superadmin||session.user.is_superadmin)} onLogout={logout}/></div></header><main className="content">{segment==='dashboard'&&sessionStorage.getItem('leadforge.passwordChangedThisSession')!=='true'&&<div className="password-notice">Recebeu uma senha temporária? <NavLink to="/conta/senha">Altere sua senha</NavLink> para proteger sua conta.</div>}{Page?<Page slug={slug} workspace={workspace}/>:<Navigate to={`/${slug}/dashboard`} replace/>}</main></div></div>
}

function Home(){const session=getSession();if(!session)return <Suspense fallback={<Skeleton/>}><LandingPage/></Suspense>;const first=session.workspaces[0];if(first)return <Navigate to={`/${first.slug}/dashboard`} replace/>;return <div className="content"><ErrorState error={new Error('Sua conta não possui workspaces ativos.')}/>{session.user.is_superadmin&&<Link className="btn" to="/admin">Ir para a administração</Link>}</div>}
function AdminGate(){const session=getSession();const me=useQuery({queryKey:['me',session?.token],queryFn:()=>api<Pick<Session,'user'|'workspaces'>>('/me'),enabled:!!session});if(!session)return <Navigate to="/login" replace/>;if(me.isLoading)return <div className="content"><Skeleton/></div>;if(me.isError)return <div className="content"><ErrorState error={me.error} retry={()=>me.refetch()}/></div>;if(!me.data?.user.is_superadmin)return <Navigate to="/" replace/>;return <Suspense fallback={<div className="content"><Skeleton/></div>}><AdminPage/></Suspense>}
export default function App(){return <Routes><Route path="/login" element={<Login/>}/><Route path="/conta/senha" element={<ChangePasswordPage/>}/><Route path="/proposta/:token" element={<Suspense fallback={<Skeleton/>}><PublicProposalPage/></Suspense>}/><Route path="/admin/*" element={<AdminGate/>}/><Route path="/" element={<Home/>}/><Route path="/:slug/*" element={<WorkspaceApp/>}/><Route path="*" element={<Navigate to="/" replace/>}/></Routes>}
