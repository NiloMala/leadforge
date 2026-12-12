import {useEffect,useState} from 'react'
import {Link} from 'react-router-dom'
import {useForm} from 'react-hook-form'
import {zodResolver} from '@hookform/resolvers/zod'
import {z} from 'zod'
import {ArrowRight,Brain,Building2,CheckCircle2,ClipboardList,Handshake,Layers3,LockKeyhole,Menu,Monitor,PlayCircle,RefreshCw,Rocket,Search,ShieldCheck,Sparkles,Wallet,Workflow,Zap} from 'lucide-react'
import {api,ApiError,message} from '../../lib/api'
import {engineColors,engineIcons} from '../../lib/modules'
import {Badge} from '../../components/ui'
import {Wordmark} from './Logo'
import {PreviewMock} from './PreviewMock'
import './landing.css'
import './landing-hero.css'

const schema=z.object({name:z.string().trim().min(2,'Informe seu nome com ao menos 2 caracteres.').max(120),email:z.email('Informe um e-mail válido.').max(190),company:z.string().trim().min(2,'Informe o nome da empresa.').max(160),phone:z.string().max(40).optional(),message:z.string().max(2000).optional(),website:z.string().max(255).optional()})
type Form=z.infer<typeof schema>

function AccessForm(){
  const [success,setSuccess]=useState('')
  const [failure,setFailure]=useState('')
  const {register,handleSubmit,setError,formState:{errors,isSubmitting}}=useForm<Form>({resolver:zodResolver(schema),defaultValues:{name:'',email:'',company:'',phone:'',message:'',website:''}})
  const submit=handleSubmit(async values=>{setFailure('');try{const result=await api<{message:string}>('/public/access-requests',{method:'POST',body:JSON.stringify({...values,website:values.website||''})});setSuccess(result.message)}catch(error){if(error instanceof ApiError&&error.status===422){Object.entries(error.fieldErrors).forEach(([field,messages])=>setError(field as keyof Form,{message:messages[0]}));setFailure('Confira os campos indicados.')}else if(error instanceof ApiError&&error.status===429)setFailure('Recebemos muitos pedidos agora. Tente novamente mais tarde.');else setFailure(message(error))}})
  if(success)return <div className="access-success" role="status"><CheckCircle2 size={28}/><h3>Solicitação enviada</h3><p>{success}</p></div>
  return <form className="access-form" noValidate onSubmit={submit}><div className="grid-2"><div className="field"><label htmlFor="access-name">Nome *</label><input id="access-name" className="input" autoComplete="name" {...register('name')} aria-invalid={!!errors.name}/>{errors.name&&<span className="field-error">{errors.name.message}</span>}</div><div className="field"><label htmlFor="access-email">E-mail *</label><input id="access-email" className="input" type="email" autoComplete="email" {...register('email')} aria-invalid={!!errors.email}/>{errors.email&&<span className="field-error">{errors.email.message}</span>}</div><div className="field"><label htmlFor="access-company">Empresa *</label><input id="access-company" className="input" autoComplete="organization" {...register('company')} aria-invalid={!!errors.company}/>{errors.company&&<span className="field-error">{errors.company.message}</span>}</div><div className="field"><label htmlFor="access-phone">Telefone</label><input id="access-phone" className="input" type="tel" autoComplete="tel" {...register('phone')} aria-invalid={!!errors.phone}/>{errors.phone&&<span className="field-error">{errors.phone.message}</span>}</div></div><div className="field"><label htmlFor="access-message">Conte sobre sua operação (opcional)</label><textarea id="access-message" className="textarea" rows={4} {...register('message')} aria-invalid={!!errors.message}/>{errors.message&&<span className="field-error">{errors.message.message}</span>}</div><input {...register('website')} name="website" className="honeypot" tabIndex={-1} autoComplete="off" aria-hidden="true"/><div className="access-form-footer"><p className="subtle">Responderemos pelo e-mail informado.</p><button className="btn btn-primary" disabled={isSubmitting}>{isSubmitting?'Enviando…':'Enviar solicitação'} <ArrowRight size={16}/></button></div>{failure&&<p className="field-error" role="alert">{failure}</p>}</form>
}

const steps=[
  {icon:Search,title:'Encontrar empresas',text:'Pesquise no radar ou importe uma lista em CSV. A deduplicação ajuda a revisar cadastros semelhantes.'},
  {icon:ShieldCheck,title:'Diagnosticar',text:'Consulte o score, a cobertura da análise e as evidências da presença digital.'},
  {icon:Layers3,title:'Recomendar soluções',text:'Relacione achados a soluções disponíveis no catálogo da sua agência.'},
  {icon:Workflow,title:'Acompanhar vendas',text:'Organize oportunidades no funil, registre tarefas, notas e histórico.'},
]

const checklist:Array<{text:string;soon?:boolean|string}>=[
  {text:'Prospecção inteligente de empresas'},
  {text:'Diagnóstico e recomendações com evidências'},
  {text:'Criação de sites e oferta de sistemas SaaS prontos'},
  {text:'CRM, propostas com aceite online e pedidos'},
]

const ecosystem=[
  {icon:Search,color:'#38bdf8',label:['Encontrar','empresas']},
  {icon:Brain,color:'#22d3ee',label:['Identificar','necessidades']},
  {icon:Monitor,color:'#38a1ff',label:['Criar','demonstrações']},
  {icon:Handshake,color:'#37d48e',label:['Negociar','e fechar']},
  {icon:Rocket,color:'#4b8dff',label:['Implantar','a solução']},
  {icon:RefreshCw,color:'#37d48e',label:['Gerar','recorrência'],soon:true},
]

export default function LandingPage(){
  const [menu,setMenu]=useState(false)
  useEffect(()=>{document.documentElement.dataset.theme='dark'},[])
  const close=()=>setMenu(false)
  return <div className="landing">
    <a className="skip-link" href="#conteudo">Ir para o conteúdo</a>
    <header className="landing-top"><div className="landing-top-inner">
      <a className="landing-brand" href="#inicio" aria-label="LeadForge, voltar ao início"><Wordmark size={27}/><span className="landing-tagline">Inteligência Comercial e<br/>Soluções Digitais</span></a>
      <nav id="landing-navigation" className={menu?'open':''} aria-label="Seções da página">
        <a href="#inicio" className="active" onClick={close}>Início</a><a href="#como-funciona" onClick={close}>Como funciona</a><a href="#motores" onClick={close}>Motores</a><a href="#custos" onClick={close}>Controle de custos</a><a href="#seguranca" onClick={close}>Segurança</a>
      </nav>
      <div className="landing-top-actions"><Link className="btn lp-btn-outline" to="/login">Entrar</Link><a className="btn lp-btn-green" href="#solicitar-acesso">Começar agora <ArrowRight size={16}/></a><button className="btn landing-nav-toggle" aria-label="Seções da página" aria-expanded={menu} aria-controls="landing-navigation" onClick={()=>setMenu(v=>!v)}><Menu size={18}/></button></div>
    </div></header>

    <main id="conteudo">
      <section className="lp-hero" id="inicio">
        <div className="lp-hero-copy">
          <div className="lp-pill"><Sparkles size={15}/>Prospecção + Vendas + Soluções Digitais</div>
          <h1>Transforme prospecção<br/>em <span className="lp-accent">receita recorrente</span></h1>
          <p className="lp-lede">Encontre empresas, diagnostique a presença digital delas, recomende as soluções certas do seu catálogo e acompanhe cada oportunidade até o fechamento, em uma única plataforma.</p>
          <ul className="lp-checks">{checklist.map(item=><li key={item.text}><CheckCircle2 size={26} fill="currentColor" stroke="#071328"/><span>{item.text}{item.soon&&<em className="lp-soon">{item.soon===true?'em breve':item.soon}</em>}</span></li>)}</ul>
          <div className="lp-cta-row"><a className="btn lp-btn-green lp-btn-lg" href="#solicitar-acesso">Começar agora <ArrowRight size={20}/></a><a className="btn lp-btn-outline lp-btn-lg" href="#ecossistema"><PlayCircle size={22}/>Ver demonstração</a></div>
          <ul className="lp-trust"><li><LockKeyhole size={16}/>Acesso por solicitação</li><li><ShieldCheck size={16}/>Dados isolados por workspace</li><li><Zap size={16}/>Custos sob controle</li></ul>
        </div>
        <div className="lp-hero-art"><PreviewMock/><p className="lp-caption"><Badge tone="warning">Exemplo ilustrativo com dados fictícios</Badge></p></div>
      </section>

      <section className="lp-ecosystem" id="ecossistema" aria-labelledby="ecosystem-title">
        <h2 id="ecosystem-title"><span/>Um ecossistema completo para vender, entregar e escalar soluções digitais<span/></h2>
        <ul className="lp-eco-grid">{ecosystem.map(item=><li key={item.label.join(' ')} className={`lp-eco-card${item.soon?' soon':''}`}><item.icon size={44} strokeWidth={1.6} color={item.color}/><span>{item.label[0]}<br/>{item.label[1]}</span>{item.soon&&<em>em breve</em>}</li>)}</ul>
        <p className="lp-eco-note">Prospecção, diagnóstico, recomendações e CRM estão disponíveis hoje. As fontes de empresas são de demonstração.</p>
      </section>

      <section className="landing-section" id="como-funciona"><div className="landing-section-intro"><div><h2>Como funciona</h2><p>Um processo simples, apoiado pelas ferramentas já disponíveis.</p></div></div><div className="landing-steps">{steps.map((step,i)=><article className="landing-step" key={step.title}><div className="landing-step-number">{String(i+1).padStart(2,'0')}</div><step.icon size={25}/><h3>{step.title}</h3><p>{step.text}</p></article>)}</div></section>
      <section className="landing-section" id="motores"><div className="landing-section-intro"><div><h2>Três motores, um caminho de evolução</h2><p>Prospecção e produção já funcionam; a recorrência está em evolução.</p></div></div><div className="landing-engines">{(['Prospecção','Produção','Recorrência'] as const).map(name=>{const Icon=engineIcons[name];return <article className="landing-engine panel" key={name} style={{'--engine-color':engineColors[name]} as React.CSSProperties}><div className="landing-engine-icon"><Icon size={25}/></div><div className="row between"><h3>{name}</h3><Badge tone={name==='Recorrência'?'warning':'success'}>{name==='Recorrência'?'Em evolução':'Disponível'}</Badge></div><p>{name==='Prospecção'?'Radar, diagnóstico, recomendações e CRM para organizar as vendas.':name==='Produção'?'Fábrica de sites por segmento, catálogo com sistemas SaaS prontos, propostas com aceite online e pedidos com checklist de implantação.':'Programa de parceiros com comissões e relatório de receita recorrente (MRR). A cobrança automática de assinaturas ainda está planejada.'}</p></article>})}</div></section>
      <section className="landing-section landing-split" id="custos"><div><div className="landing-section-symbol"><Wallet size={27}/></div><h2>Controle de custos antes de executar</h2><p>Pesquisas e diagnósticos consomem créditos. A pesquisa mostra uma estimativa e o saldo antes da confirmação. O saldo reservado é ajustado ao consumo real após a operação.</p></div><div className="landing-detail-list"><div><CheckCircle2 size={19}/><span>Estimativa visível antes da pesquisa</span></div><div><CheckCircle2 size={19}/><span>Reserva do saldo durante o processamento</span></div><div><CheckCircle2 size={19}/><span>Histórico de movimentações e consumo</span></div></div></section>
      <section className="landing-section landing-split" id="seguranca"><div><div className="landing-section-symbol"><LockKeyhole size={27}/></div><h2>Espaços separados e ações rastreáveis</h2><p>Cada agência trabalha em seu workspace. Papéis e permissões definem o acesso, e a trilha de auditoria registra ações relevantes.</p></div><div className="landing-detail-list"><div><Building2 size={19}/><span>Dados isolados por workspace</span></div><div><ShieldCheck size={19}/><span>Permissões por perfil</span></div><div><ClipboardList size={19}/><span>Trilha de auditoria</span></div></div></section>
      <section className="landing-access" id="solicitar-acesso"><div><h2>Solicitar acesso</h2><p>Conte quem você é e como sua agência trabalha. Entraremos em contato pelo e-mail informado.</p></div><div className="panel panel-pad"><AccessForm/></div></section>
    </main>
    <footer className="landing-footer"><Wordmark size={20}/><span>© LeadForge</span><Link to="/login">Entrar</Link></footer>
  </div>
}
