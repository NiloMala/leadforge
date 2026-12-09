import {useState} from 'react'
import {Link,NavLink,Route,Routes,useLocation,useNavigate} from 'react-router-dom'
import {useQueryClient} from '@tanstack/react-query'
import {ArrowLeft,HandCoins,Handshake,LayoutDashboard,Menu,ShieldCheck,UserRoundPlus,Users,Wallet,Zap} from 'lucide-react'
import {api,getSession,setSession} from '../../lib/api'
import {UserMenu} from '../../components/UserMenu'
import {AdminOverviewPage} from './OverviewPage'
import {AdminWorkspacesPage,AdminWorkspaceDetailPage} from './WorkspacesPage'
import {AdminAccessRequestsPage} from './AccessRequestsPage'
import AdminPartnerProductsPage from '../partners/AdminPartnerProductsPage'
import AdminConversionsPage from '../partners/AdminConversionsPage'
import './admin.css'

export default function AdminPage(){
  const [menu,setMenu]=useState(false)
  const navigate=useNavigate(),location=useLocation(),qc=useQueryClient()
  const session=getSession()
  const appRoute=session?.workspaces[0]?`/${session.workspaces[0].slug}/dashboard`:'/'
  const logout=async()=>{try{await api('/auth/logout',{method:'POST'})}finally{setSession(null);qc.clear();navigate('/login')}}
  return <div className="admin-shell"><aside className="admin-sidebar"><div className="mobile-nav"><button className="btn btn-sm" onClick={()=>setMenu(v=>!v)} aria-expanded={menu} aria-controls="admin-navigation" aria-label="Abrir navegação"><Menu size={18}/></button><Link className="logo" to="/admin"><Zap className="logo-mark" fill="currentColor" size={26}/>LeadForge</Link></div><Link className="logo admin-desktop-logo" to="/admin"><Zap className="logo-mark" fill="currentColor" size={28}/>LeadForge</Link><div className="admin-sidebar-caption">Administração da plataforma</div><nav id="admin-navigation" aria-label="Administração" className={menu?'open':''}><NavLink end to="/admin" className={({isActive})=>`nav-link ${isActive?'active':''}`} onClick={()=>setMenu(false)}><LayoutDashboard size={18}/>Visão geral</NavLink><NavLink to="/admin/workspaces" className={({isActive})=>`nav-link ${isActive?'active':''}`} onClick={()=>setMenu(false)}><Users size={18}/>Workspaces</NavLink><NavLink to="/admin/access-requests" className={({isActive})=>`nav-link ${isActive?'active':''}`} onClick={()=>setMenu(false)}><UserRoundPlus size={18}/>Solicitações de acesso</NavLink><NavLink to="/admin/partner-products" className={({isActive})=>`nav-link ${isActive?'active':''}`} onClick={()=>setMenu(false)}><Handshake size={18}/>Produtos parceiros</NavLink><NavLink to="/admin/referral-conversions" className={({isActive})=>`nav-link ${isActive?'active':''}`} onClick={()=>setMenu(false)}><HandCoins size={18}/>Comissões</NavLink><div className="divider" style={{margin:'18px 0'}}/><Link to={appRoute} className="nav-link" onClick={()=>setMenu(false)}><ArrowLeft size={18}/>Voltar ao app</Link></nav><div className="admin-sidebar-foot"><ShieldCheck size={17}/>Acesso restrito ao superadministrador</div></aside><div className="admin-main"><header className="admin-topbar"><div><span className="subtle">Plataforma LeadForge</span><strong>{location.pathname.includes('workspaces')?'Workspaces':location.pathname.includes('access-requests')?'Solicitações de acesso':location.pathname.includes('partner-products')?'Produtos parceiros':location.pathname.includes('referral-conversions')?'Comissões':'Visão geral'}</strong></div><div className="row"><Wallet size={16} className="subtle"/><UserMenu name={session?.user.name||'Administrador'} role="Superadministrador" isSuperadmin onLogout={logout}/></div></header><main className="admin-content"><Routes><Route index element={<AdminOverviewPage/>}/><Route path="workspaces" element={<AdminWorkspacesPage/>}/><Route path="workspaces/:id" element={<AdminWorkspaceDetailPage/>}/><Route path="access-requests" element={<AdminAccessRequestsPage/>}/><Route path="partner-products" element={<AdminPartnerProductsPage/>}/><Route path="referral-conversions" element={<AdminConversionsPage/>}/><Route path="*" element={<AdminOverviewPage/>}/></Routes></main></div></div>
}
