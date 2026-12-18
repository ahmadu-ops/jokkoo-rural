// Cumule les touches d'un appel : fini quand max_digits atteint ou sur « # »
export function addKey(digits,key,max){
  if(key==='#') return {digits,done:true};
  const d=digits+key; return {digits:d,done:d.length>=max};
}
