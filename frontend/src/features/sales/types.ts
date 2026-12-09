import type {Company} from '../../lib/types'

export type ProposalStatus='draft'|'sent'|'accepted'|'declined'|'canceled'
export type ProposalItem={name:string;description:string|null;kind:'one_time'|'recurring';quantity:number;unit_price_cents:number;line_total_cents?:number;product_id:number|null}
export type ProposalContent={items:ProposalItem[];discount_cents:number;scope:string|null;exclusions:string|null;delivery_days:number|null;revisions:number|null;support:string|null;payment_terms:string|null;terms:string|null}
export type ProposalVersion={id:number;version:number;content:ProposalContent;one_time_cents:number;recurring_cents:number;discount_cents:number;locked_at:string|null;created_at:string}
export type Acceptance={name:string;email:string;ip_address:string|null;accepted_at:string}
export type Proposal={id:number;number:string;title:string;status:ProposalStatus;company_id:number;company?:Company;opportunity_id:number|null;current_version:number;valid_until:string|null;sent_at:string|null;accepted_at:string|null;declined_at:string|null;decline_reason:string|null;one_time_cents?:number;recurring_cents?:number;versions?:ProposalVersion[];acceptance?:Acceptance|null;order?:{id:number;number:string;status:string}|null}
export type SentProposal=Proposal&{token:string;public_url:string}
export type PublicProposal={number:string;title:string;status:ProposalStatus|'expired';company_name:string|null;seller_name:string;valid_until:string|null;sent_at:string|null;accepted_at:string|null;declined_at:string|null;version:number;content:ProposalContent;one_time_cents:number;recurring_cents:number;discount_cents:number;can_respond:boolean;notice:string}
export type OrderStatus='awaiting_payment'|'onboarding'|'completed'|'canceled'
export type PaymentStatus='pending'|'paid'|'refund_due'|'refunded'
export type ChecklistItem={key:string;label:string;done:boolean;done_at:string|null}
export type Order={id:number;number:string;status:OrderStatus;payment_status:PaymentStatus;company_id:number;company?:Company;proposal_id:number;proposal?:{id:number;number:string;title:string};proposal_version:number;one_time_cents:number;recurring_cents:number;checklist:ChecklistItem[];paid_at:string|null;payment_reference:string|null;completed_at:string|null;canceled_at:string|null;cancel_reason:string|null}
export type RevenueReport={period:{from:string;to:string};source:'customer_contracts';mrr_cents:number;active_recurring_orders:number;one_time_paid_in_period_cents:number;orders_in_period:number;orders_by_status:Record<OrderStatus,number>;awaiting_payment_cents:number;refund_due_count:number}
export type ProposalReport={period:{from:string;to:string};sent:number;accepted:number;declined:number;pending:number;acceptance_rate:number|null;avg_days_to_accept:number|null;by_status:Record<ProposalStatus,number>}

export const proposalLabels:Record<ProposalStatus|'expired',string>={draft:'Rascunho',sent:'Enviada',accepted:'Aceita',declined:'Recusada',canceled:'Cancelada',expired:'Expirada'}
export const orderLabels:Record<OrderStatus,string>={awaiting_payment:'Aguardando pagamento',onboarding:'Em onboarding',completed:'Concluído',canceled:'Cancelado'}
export const paymentLabels:Record<PaymentStatus,string>={pending:'Pendente',paid:'Pago',refund_due:'Reembolso pendente',refunded:'Reembolsado'}
export const dateOnly=(iso:string|null|undefined)=>iso?iso.slice(0,10).split('-').reverse().join('/'):'—'
export const statusTone=(status:string):'neutral'|'info'|'success'|'warning'|'danger'=>status==='accepted'||status==='completed'||status==='paid'?'success':status==='sent'||status==='onboarding'?'info':status==='declined'||status==='canceled'||status==='refunded'?'danger':status==='refund_due'||status==='awaiting_payment'?'warning':'neutral'
