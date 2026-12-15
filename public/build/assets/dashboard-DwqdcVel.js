import{i as E}from"./datepicker-DWdH-Ouy.js";import"./flatpickr.min-Cc3t1Oke.js";import"./timepicker-BgMmsOv3.js";document.addEventListener("DOMContentLoaded",()=>{const w=document.querySelector("[data-dashboard-summary-section]");if(w){const y=w.getAttribute("data-dashboard-summary-url");if(y){const r=(o,n,s=700)=>{o.querySelector(".animate-pulse")&&(o.innerText="0");const p=parseInt(o.innerText.replace(/,/g,""))||0,d=parseInt(n)||0;if(p===d){o.innerText=d.toLocaleString();return}const u=d-p,m=performance.now(),g=a=>{const t=a-m,e=Math.min(t/s,1),i=e*(2-e),x=Math.floor(p+u*i);o.innerText=x.toLocaleString(),e<1?requestAnimationFrame(g):o.innerText=d.toLocaleString()};requestAnimationFrame(g)};(async()=>{try{const o=await fetch(y,{headers:{"X-Requested-With":"XMLHttpRequest",Accept:"application/json"}});if(!o.ok)throw new Error("Dashboard summary fetch failed");const n=await o.json();n.success&&n.data&&Object.entries(n.data).forEach(([s,c])=>{w.querySelectorAll(`[data-dashboard-count="${s}"]`).forEach(d=>{r(d,c)})})}catch(o){console.warn("Dashboard Summary Error:",o),w.querySelectorAll("[data-dashboard-count]").forEach(s=>{s.querySelector(".animate-pulse")&&(s.innerText="0")})}})()}}const f=document.querySelector("[data-worked-time-section]");if(f){const y=f.querySelectorAll("[data-worked-time-filter]");document.getElementById("custom-datepicker-container");const r=document.getElementById("worked-time-datepicker"),l=f.querySelector("[data-worked-time-load-more-btn]"),o=f.querySelector("[data-worked-time-load-more-container]");let n=!1;const s=(a=0)=>{const t=new Date;t.setDate(t.getDate()+a);const e=t.getFullYear(),i=String(t.getMonth()+1).padStart(2,"0"),x=String(t.getDate()).padStart(2,"0");return`${e}-${i}-${x}`},c=a=>a?a.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#039;"):"",p=a=>a.map(t=>{const e=t.end_time==="Running"?'<span class="text-success-300 font-semibold">Running</span>':c(t.end_time),i=t.shift_working_hour==="Day Off"?'<span class="inline-flex items-center text-xs font-bold text-amber-700 dark:text-amber-400">Day Off</span>':c(t.shift_working_hour);return`
                <tr class="hover:bg-bgray-50/50 dark:hover:bg-darkblack-500/20 transition duration-150">
                    <td class="py-3.5 text-sm text-bgray-900 dark:text-white font-semibold">
                        <div class="flex items-center gap-2">
                            ${t.user_avatar_html||""}
                            <span>${c(t.user_name)}</span>
                        </div>
                    </td>
                    <td class="py-3.5 text-sm text-bgray-900 dark:text-white font-semibold">${c(t.date)}</td>
                    <td class="py-3.5 text-sm font-semibold text-bgray-900 dark:text-white">${c(t.start_time)}</td>
                    <td class="py-3.5 text-sm font-semibold text-bgray-900 dark:text-white">${e}</td>
                    <td class="py-3.5 text-sm font-semibold text-bgray-900 dark:text-white">${c(t.total_worked_time)}</td>
                    <td class="py-3.5 text-sm font-semibold text-bgray-900 dark:text-white">${i}</td>
                </tr>
            `}).join(""),d=(a,t)=>{f.setAttribute("data-worked-time-has-more",a?"true":"false"),f.setAttribute("data-worked-time-next-page",t||""),o&&o.classList.toggle("hidden",!a)},u=async(a,t=1,e=!1)=>{const i=document.getElementById("worked-time-table-body");if(!(!i||n)){n=!0,f.setAttribute("data-worked-time-date",a),e?l&&(l.disabled=!0,l.textContent="Loading More..."):(d(!1,""),i.innerHTML=`
                    <tr>
                        <td colspan="6" class="py-8 text-center text-sm text-bgray-500 dark:text-bgray-300">
                            <span class="inline-block animate-pulse">Loading worked time...</span>
                        </td>
                    </tr>
                `);try{const x=f.getAttribute("data-worked-time-url"),M=await fetch(`${x}?date=${encodeURIComponent(a)}&page=${t}`,{headers:{"X-Requested-With":"XMLHttpRequest",Accept:"application/json"}});if(!M.ok)throw new Error("Worked time fetch failed");const b=await M.json();b.success&&Array.isArray(b.data)&&(e?b.data.length>0&&i.insertAdjacentHTML("beforeend",p(b.data)):b.data.length===0?i.innerHTML=`
                            <tr>
                                <td colspan="6" class="py-8 text-center text-sm text-bgray-500 dark:text-bgray-300">No worked time logged for this date.</td>
                            </tr>
                        `:i.innerHTML=p(b.data),d(!!b.has_more_pages,b.next_page))}catch(x){console.error("Worked Time Load Error:",x),e||(i.innerHTML=`
                        <tr>
                            <td colspan="6" class="py-8 text-center text-sm text-red-500">Failed to load worked time.</td>
                        </tr>
                    `)}finally{n=!1,l&&(l.disabled=!1,l.textContent="Load More")}}};l&&l.addEventListener("click",()=>{if(!(f.getAttribute("data-worked-time-has-more")==="true"))return;const t=f.getAttribute("data-worked-time-date")||s(0),e=parseInt(f.getAttribute("data-worked-time-next-page"),10);e&&u(t,e,!0)});const m=a=>{y.forEach(t=>{const i=t.getAttribute("data-worked-time-filter")===a;t.setAttribute("aria-pressed",i?"true":"false"),t.classList.toggle("active",i)})},g=a=>{const t=document.getElementById("view-all-daily-time");if(t){const e=t.getAttribute("data-base-url");e&&(t.href=`${e}?from_date=${a}&to_date=${a}`)}};r&&E("#worked-time-datepicker",{onChange:(a,t)=>{if(t){const e=s(0),i=s(-1);m(t===e?"today":t===i?"yesterday":null),u(t),g(t)}}}),y.forEach(a=>{a.addEventListener("click",()=>{const t=a.getAttribute("data-worked-time-filter");if(t==="today"){const e=s(0);r&&(r.value=e,r._flatpickr&&r._flatpickr.setDate(e)),m("today"),u(e),g(e)}else if(t==="yesterday"){const e=s(-1);r&&(r.value=e,r._flatpickr&&r._flatpickr.setDate(e)),m("yesterday"),u(e),g(e)}})})}const h=document.querySelector("[data-running-tasks-card]");if(h){const y=h.querySelector("[data-running-tasks-table-body]"),r=h.querySelector("[data-running-tasks-load-more-btn]"),l=h.querySelector("[data-running-tasks-load-more-container]"),o=h.querySelector("[data-running-tasks-empty-row]");let n=!1;const s=d=>d?d.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#039;"):"",c=(d,u,m="...")=>d?d.length>u?d.substring(0,u)+m:d:"",p=async()=>{if(n||!(h.getAttribute("data-running-tasks-has-more")==="true"))return;const u=h.getAttribute("data-running-tasks-url"),m=h.getAttribute("data-running-tasks-next-page");if(!(!u||!m)){n=!0,r&&(r.disabled=!0,r.textContent="Loading More...");try{const g=await fetch(`${u}?page=${m}`,{headers:{"X-Requested-With":"XMLHttpRequest",Accept:"application/json"}});if(!g.ok)throw new Error("Failed to load running tasks");const a=await g.json();a.success&&a.data&&(a.data.length>0&&o&&o.classList.add("hidden"),a.data.forEach(t=>{const e=document.createElement("tr");e.className="hover:bg-bgray-50/50 dark:hover:bg-darkblack-500/20 transition duration-150";const i=`/tasks/${t.task_id}/edit`;e.innerHTML=`
                            <td class="py-3.5 text-sm text-bgray-900 dark:text-white font-semibold">
                                <div class="flex items-center gap-2">
                                    ${t.user_avatar_html||""}
                                    <span>${s(t.user_name)}</span>
                                </div>
                            </td>
                            <td class="py-3.5 text-sm font-semibold text-success-300 hover:text-success-400 transition-colors">
                                <a href="${i}">
                                    ${s(c(t.task_name,30))}
                                </a>
                            </td>
                            <td class="py-3.5 text-sm font-semibold text-bgray-900 dark:text-white">${s(t.estimated_time)}</td>
                            <td class="py-3.5 text-sm ${s(t.color_class)}">${s(t.worked_time)}</td>
                        `,y.appendChild(e)}),h.setAttribute("data-running-tasks-has-more",a.has_more_pages?"true":"false"),h.setAttribute("data-running-tasks-next-page",a.next_page||""),a.has_more_pages||l&&l.classList.add("hidden"))}catch(g){console.error("Running Tasks Load Error:",g)}finally{n=!1,r&&(r.disabled=!1,r.textContent="Load More")}}};r&&r.addEventListener("click",p)}const L=document.querySelectorAll("[data-dashboard-tile]"),k=document.getElementById("dashboard-tile-modal"),v=document.getElementById("dashboard-tile-modal-content"),A=document.querySelector("[data-dashboard-summary-section]");if(L.length>0&&k&&v&&A){const y=A.getAttribute("data-dashboard-tile-url");L.forEach(l=>{l.addEventListener("click",async()=>{const o=l.getAttribute("data-dashboard-tile");k.classList.remove("hidden"),k.classList.add("flex"),v.innerHTML=`
                    <div class="flex items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                        <h3 class="text-xl font-bold text-bgray-900 dark:text-white">Loading...</h3>
                        <button type="button" data-dashboard-tile-close class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-bgray-500 hover:bg-bgray-100 hover:text-bgray-900 dark:text-bgray-300 dark:hover:bg-darkblack-500 dark:hover:text-white transition-colors duration-200">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                        </button>
                    </div>
                    <div class="flex-1 p-6 flex justify-center items-center">
                        <span class="animate-pulse text-bgray-500 font-semibold text-lg">Fetching records...</span>
                    </div>
                `;try{const n=await fetch(`${y}?type=${o}`,{headers:{"X-Requested-With":"XMLHttpRequest",Accept:"application/json"}});if(!n.ok)throw new Error("Failed to load tile details");const s=await n.json();s.success&&s.html&&(v.innerHTML=s.html)}catch(n){console.error("Tile Details Load Error:",n),v.innerHTML=`
                        <div class="flex items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                            <h3 class="text-xl font-bold text-bgray-900 dark:text-white">Error</h3>
                            <button type="button" data-dashboard-tile-close class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-bgray-500 hover:bg-bgray-100 hover:text-bgray-900 dark:text-bgray-300 dark:hover:bg-darkblack-500 dark:hover:text-white transition-colors duration-200">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>
                        <div class="flex-1 p-6 flex justify-center items-center">
                            <span class="text-red-500 font-semibold">Failed to load details. Please try again.</span>
                        </div>
                    `}})});const r=document.querySelector("[data-dashboard-tile-overlay]");r&&r.addEventListener("click",()=>{k.classList.add("hidden"),k.classList.remove("flex")}),document.addEventListener("click",l=>{l.target.closest("[data-dashboard-tile-close]")&&(k.classList.add("hidden"),k.classList.remove("flex"))})}});
