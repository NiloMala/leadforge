import {useEffect,useState} from 'react'
import {NavLink} from 'react-router-dom'
import {ChevronDown,ChevronRight,Layers3,Search,ShieldCheck,Workflow} from 'lucide-react'
import type {LucideIcon} from 'lucide-react'

export type NavModule={id:string;label:string;permission:string;route:string;icon:LucideIcon}
type Entry={type:'link';id:string}|{type:'group';id:string;label:string;icon:LucideIcon;items:string[]}
type Section={label?:string;entries:Entry[]}

const sections:Section[]=[
  {entries:[{type:'link',id:'dashboard'},{type:'link',id:'today'},{type:'link',id:'reports'}]},
  {label:'Comercial',entries:[
    {type:'group',id:'prospecting',label:'Prospecção',icon:Search,items:['radar','searches','engagement','intelligence','funnel']},
    {type:'group',id:'sales',label:'Vendas',icon:Workflow,items:['crm','tasks','proposals','orders']},
  ]},
  {label:'Produção',entries:[{type:'group',id:'production',label:'Soluções',icon:Layers3,items:['catalog','sites','partners']}]},
  {label:'Sistema',entries:[{type:'group',id:'admin',label:'Administração',icon:ShieldCheck,items:['credits','integrations','audit']}]},
]

export function SidebarNav({slug,permissions,segment,modules,onNavigate}:{slug:string;permissions:string[];segment:string;modules:NavModule[];onNavigate:()=>void}){
  const byId=new Map(modules.map(m=>[m.id,m]))
  const visible=(id:string)=>{const m=byId.get(id);return m&&permissions.includes(m.permission)?m:null}
  const groupOf=(items:string[])=>items.some(id=>byId.get(id)?.route===segment)
  const [open,setOpen]=useState<Record<string,boolean>>({})
  // Abre automaticamente o grupo da página atual; os demais ficam como o usuário deixou.
  useEffect(()=>{const next:Record<string,boolean>={};sections.forEach(s=>s.entries.forEach(e=>{if(e.type==='group'&&groupOf(e.items))next[e.id]=true}));if(Object.keys(next).length)setOpen(o=>({...o,...next}))},[segment])
  return <nav aria-label="Navegação principal" className="side-nav">{sections.map((section,index)=>{
    const entries=section.entries.map(entry=>{
      if(entry.type==='link'){const m=visible(entry.id);return m?{entry,links:[m]}:null}
      const links=entry.items.map(visible).filter(Boolean) as NavModule[]
      return links.length?{entry,links}:null
    }).filter(Boolean) as Array<{entry:Entry;links:NavModule[]}>
    if(!entries.length)return null
    return <div className="side-section" key={section.label||index}>{section.label&&<div className="side-label">{section.label}</div>}{entries.map(({entry,links})=>{
      if(entry.type==='link'){const m=links[0];return <NavLink key={m.id} className={({isActive})=>`side-link ${isActive?'active':''}`} to={`/${slug}/${m.route}`} onClick={onNavigate}><m.icon size={16}/><span>{m.label}</span></NavLink>}
      const Icon=entry.icon,expanded=!!open[entry.id],current=groupOf(entry.items)
      return <div key={entry.id} className="side-group">
        <button type="button" className={`side-link side-toggle ${current?'current':''}`} aria-expanded={expanded} aria-controls={`side-sub-${entry.id}`} onClick={()=>setOpen(o=>({...o,[entry.id]:!o[entry.id]}))}><Icon size={16}/><span>{entry.label}</span>{expanded?<ChevronDown size={14} className="side-chevron"/>:<ChevronRight size={14} className="side-chevron"/>}</button>
        {expanded&&<div className="side-sub" id={`side-sub-${entry.id}`}>{links.map(m=><NavLink key={m.id} className={({isActive})=>`side-sublink ${isActive?'active':''}`} to={`/${slug}/${m.route}`} onClick={onNavigate}>{m.label}</NavLink>)}</div>}
      </div>
    })}</div>
  })}</nav>
}
