import {Activity,Building2,Eye,Globe2,LayoutDashboard,Layers3,ListTodo,PlugZap,Repeat2,Search,ShieldCheck,Wallet,Workflow} from 'lucide-react'
export const modules=[
  {id:'dashboard',engine:'Visão geral',label:'Dashboard',permission:'dashboard.view',route:'dashboard',icon:LayoutDashboard},
  {id:'radar',engine:'Prospecção',label:'Radar de empresas',permission:'companies.view',route:'radar',icon:Building2},
  {id:'engagement',engine:'Prospecção',label:'Quem abriu',permission:'companies.view',route:'engagement',icon:Eye},
  {id:'intelligence',engine:'Prospecção',label:'Inteligência comercial',permission:'companies.view',route:'intelligence',icon:Activity},
  {id:'crm',engine:'Prospecção',label:'CRM',permission:'crm.view',route:'crm',icon:Workflow},
  {id:'tasks',engine:'Prospecção',label:'Tarefas',permission:'crm.view',route:'tasks',icon:ListTodo},
  {id:'catalog',engine:'Produção',label:'Catálogo de soluções',permission:'catalog.view',route:'catalog',icon:Layers3},
  {id:'sites',engine:'Produção',label:'Sites',permission:'sites.view',route:'sites',icon:Globe2},
  {id:'credits',engine:'Administração',label:'Créditos e consumo',permission:'credits.view',route:'credits',icon:Wallet},
  {id:'integrations',engine:'Administração',label:'Integrações',permission:'integrations.manage',route:'integrations',icon:PlugZap},
  {id:'audit',engine:'Administração',label:'Auditoria',permission:'audit.view',route:'audit',icon:ShieldCheck},
] as const
export const engineIcons={Prospecção:Search,Produção:Layers3,Recorrência:Repeat2,Administração:ShieldCheck}
export const engineColors={Prospecção:'var(--blue)',Produção:'var(--green)',Recorrência:'var(--amber)'}
export const segments=['barbearia','odontologia','clinica','escola_privada','restaurante','imobiliaria','comercio','prestador_servico','salao_beleza','pet_shop','academia','oficina_mecanica','advocacia_contabilidade']
export const labelize=(s:string)=>({new:'Nova',qualified:'Qualificada',disqualified:'Desqualificada',open:'Aberta',won:'Ganha',lost:'Perdida',queued:'Na fila',running:'Em andamento',succeeded:'Concluída',failed:'Falhou',review:'Revisar',created:'Criada',merged:'Mesclada',blocked:'Bloqueada',site:'Site',system:'Sistema',automation:'Automação',service:'Serviço',high:'Alta',medium:'Média',low:'Baixa',barbearia:'Barbearia',salao_beleza:'Salão de beleza e estética',pet_shop:'Pet shop e veterinária',academia:'Academia e esportes',oficina_mecanica:'Oficina mecânica',advocacia_contabilidade:'Advocacia e contabilidade',odontologia:'Odontologia',clinica:'Clínica',escola_privada:'Escola privada',restaurante:'Restaurante',imobiliaria:'Imobiliária',comercio:'Comércio',prestador_servico:'Prestador de serviço'} as Record<string,string>)[s]||s.replaceAll('_',' ')
