export type CommissionStatus='pending'|'approved'|'paid'|'reversed'
export type PartnerProduct={id:number;name:string;slug:string;tagline:string|null;description:string|null;segments:string[];demo_url:string|null;video_url?:string|null;price_cents:number|null;commission_percent:number;referral_url:string}
export type PartnerCatalog={referral_code:string;data:PartnerProduct[]}
export type AdminPartnerProduct=Omit<PartnerProduct,'referral_url'>&{landing_url:string;active:boolean}
export type Conversion={id:number;customer_name:string;payment_cents:number;commission_percent:number;commission_cents:number;status:CommissionStatus;paid_on:string;approved_at:string|null;payout_at:string|null;reversed_at:string|null;reversal_reason:string|null;product:{id:number;name:string;slug:string}|null;partner_product_id:number;workspace_id?:number;workspace_name?:string|null;external_ref?:string|null}
export type CommissionSummary={count:number;commission_cents:number}
export type PartnerStatement={summary:Record<CommissionStatus,CommissionSummary>;to_receive_cents:number;conversions:import('../../lib/types').Page<Conversion>}
export const statusLabels:Record<CommissionStatus,string>={pending:'Pendente',approved:'Aprovada',paid:'Paga',reversed:'Estornada'}
export const statusTone=(status:CommissionStatus):'warning'|'info'|'success'|'danger'=>status==='pending'?'warning':status==='approved'?'info':status==='paid'?'success':'danger'
export const partnerSegments:Record<string,string>={barbearia:'Barbearia',odontologia:'Odontologia',clinica:'Clínica',escola_privada:'Escola privada',restaurante:'Restaurante',imobiliaria:'Imobiliária',comercio:'Comércio',prestador_servico:'Prestador de serviço',salao_beleza:'Salão de beleza e estética',pet_shop:'Pet shop e veterinária',academia:'Academia e esportes',oficina_mecanica:'Oficina mecânica',advocacia_contabilidade:'Advocacia e contabilidade'}
export const partnerSegmentLabel=(key:string)=>partnerSegments[key]||key.replaceAll('_',' ')
