/** Marca do LeadForge: barras ascendentes com seta de crescimento. */
export function LogoMark({size=32}:{size?:number}){
  return <svg width={size} height={size} viewBox="0 0 40 40" aria-hidden="true" focusable="false">
    <rect x="4" y="25" width="8" height="11" rx="1.8" fill="#37d48e"/>
    <rect x="15" y="18" width="8" height="18" rx="1.8" fill="#37d48e"/>
    <rect x="26" y="11" width="8" height="25" rx="1.8" fill="#4b8dff"/>
    <path d="M5 17 L17 9 L23 13 L35 4" fill="none" stroke="#4be38a" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round"/>
    <path d="M29 3.5 H35.5 V10" fill="none" stroke="#4be38a" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round"/>
  </svg>
}

export function Wordmark({size=28}:{size?:number}){
  return <span className="lp-wordmark" style={{fontSize:size}}><LogoMark size={size*1.25}/><span>Lead<b>Forge</b></span></span>
}
