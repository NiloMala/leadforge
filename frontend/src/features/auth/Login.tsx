import {useState} from 'react'
import {useNavigate} from 'react-router-dom'
import {useForm} from 'react-hook-form'
import {zodResolver} from '@hookform/resolvers/zod'
import {z} from 'zod'
import {Zap} from 'lucide-react'
import {api,ApiError,setSession} from '../../lib/api'
import type {Session} from '../../lib/types'
import {useApiError} from '../../components/ui'
const schema=z.object({email:z.email('Informe um e-mail válido.'),password:z.string().min(1,'Informe a senha.')})
type Form=z.infer<typeof schema>
export function Login(){const navigate=useNavigate();const onError=useApiError();const [busy,setBusy]=useState(false);const {register,handleSubmit,setError,formState:{errors}}=useForm<Form>({resolver:zodResolver(schema)});const submit=async(data:Form)=>{setBusy(true);try{const session=await api<Session>('/auth/login',{method:'POST',body:JSON.stringify(data)});setSession(session);sessionStorage.setItem('leadforge.passwordChangedThisSession','false');navigate(session.workspaces[0]?`/${session.workspaces[0].slug}/dashboard`:session.user.is_superadmin?'/admin':'/')}catch(e){if(e instanceof ApiError&&e.fieldErrors.email)setError('email',{message:e.fieldErrors.email[0]});else onError(e)}finally{setBusy(false)}};return <div className="login"><div className="panel login-card"><div className="logo" style={{padding:0,marginBottom:30}}><Zap className="logo-mark" fill="currentColor"/>LeadForge</div><h1>Acesse sua operação comercial</h1><p className="subtle">Entre com sua conta para continuar.</p><form className="stack" onSubmit={handleSubmit(submit)}><div className="field"><label htmlFor="email">E-mail</label><input id="email" className="input" type="email" autoComplete="username" {...register('email')}/>{errors.email&&<span className="field-error">{errors.email.message}</span>}</div><div className="field"><label htmlFor="password">Senha</label><input id="password" className="input" type="password" autoComplete="current-password" {...register('password')}/>{errors.password&&<span className="field-error">{errors.password.message}</span>}</div><button className="btn btn-primary" disabled={busy}>{busy?'Entrando…':'Entrar'}</button></form></div></div>}
