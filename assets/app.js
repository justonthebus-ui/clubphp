"use strict";
// 活動類型選了哪一種，就只顯示那一種的專屬欄位（後端仍會再檢查一次）
const type=document.getElementById("f_activity_type");
const groups=document.querySelectorAll("fieldset[data-subtype]");
if(type&&groups.length){
  const sync=()=>groups.forEach(g=>{g.hidden=g.dataset.subtype!==type.value;g.disabled=g.hidden;});
  type.addEventListener("change",sync);sync();
}
document.querySelectorAll(".print").forEach(b=>b.addEventListener("click",()=>window.print()));
// 匯出 CSV：開頭加 BOM，Excel 打開中文才不會亂碼
document.querySelectorAll(".export-query").forEach(button=>button.addEventListener("click",()=>{
  const table=button.closest(".panel").querySelector("table");
  const cell=v=>{let s=v.trim();if(/^[=+\-@]/.test(s))s="'"+s;return '"'+s.replaceAll('"','""')+'"';};
  const csv=[...table.rows].map(r=>[...r.cells].map(c=>cell(c.innerText)).join(",")).join("\r\n");
  const link=document.createElement("a"),url=URL.createObjectURL(new Blob(["\uFEFF",csv],{type:"text/csv;charset=utf-8"}));
  link.href=url;link.download=button.dataset.name+".csv";document.body.append(link);link.click();link.remove();
  setTimeout(()=>URL.revokeObjectURL(url),1000);
}));
