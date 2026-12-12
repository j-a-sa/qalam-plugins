<script nonce="{{ \App\Core\Security\Csp::nonce() }}" id="qalam-sections-js">
(function(){var D=document,W=window,A="٠١٢٣٤٥٦٧٨٩";
D.querySelectorAll("[data-qs-tabs]").forEach(function(r){var list=r.querySelector("[role=tablist]");if(!list)return;var tabs=[].slice.call(list.querySelectorAll("[role=tab]")),panels=tabs.map(function(t){return D.getElementById(t.getAttribute("aria-controls"))}),v=r.getAttribute("data-qs-tabs")==="vertical";if(!tabs.length)return;
function sel(i,f){tabs.forEach(function(t,j){var on=i===j;t.setAttribute("aria-selected",on?"true":"false");t.tabIndex=on?0:-1;if(panels[j])panels[j].hidden=!on});if(f)tabs[i].focus()}
tabs.forEach(function(t,i){t.addEventListener("click",function(){sel(i)});t.addEventListener("keydown",function(e){var n=tabs.length,rtl=getComputedStyle(list).direction==="rtl",nx=v?"ArrowDown":(rtl?"ArrowLeft":"ArrowRight"),pv=v?"ArrowUp":(rtl?"ArrowRight":"ArrowLeft"),j=e.key===nx?(i+1)%n:e.key===pv?(i-1+n)%n:e.key==="Home"?0:e.key==="End"?n-1:-1;if(j>-1){e.preventDefault();sel(j,true)}})});
list.hidden=false;r.classList.add("qs-tabs-on");sel(0)});
D.querySelectorAll("[data-qs-menu]").forEach(function(n){var b=n.querySelector(".qs-menu-toggle");if(!b)return;function set(o){b.setAttribute("aria-expanded",o?"true":"false");n.classList.toggle("qs-menu-open",o)}b.hidden=false;n.classList.add("qs-menu-js");b.addEventListener("click",function(){set(b.getAttribute("aria-expanded")!=="true")});n.addEventListener("keydown",function(e){if(e.key==="Escape"&&b.getAttribute("aria-expanded")==="true"){set(false);b.focus()}})});
D.querySelectorAll("[data-qs-acc]").forEach(function(r){var ds=[].slice.call(r.querySelectorAll("details"));ds.forEach(function(d){d.addEventListener("toggle",function(){if(d.open)ds.forEach(function(o){if(o!==d)o.open=false})})})});
D.querySelectorAll("[data-qs-slider]").forEach(function(r){var t=r.querySelector(".qs-tst"),n=r.querySelector(".qs-tst-nav");if(!t||!n)return;n.hidden=false;[].slice.call(n.querySelectorAll("button")).forEach(function(b){b.addEventListener("click",function(){var i=t.querySelector("li"),w=i?i.getBoundingClientRect().width:t.clientWidth,s=(getComputedStyle(t).direction==="rtl"?-1:1)*(b.hasAttribute("data-qs-prev")?-1:1);t.scrollBy({left:s*w,behavior:W.matchMedia&&W.matchMedia("(prefers-reduced-motion: reduce)").matches?"auto":"smooth"})})})});
D.querySelectorAll("[data-qs-ba]").forEach(function(b){var i=b.querySelector("input[type=range]");if(!i)return;function set(){b.style.setProperty("--qs-pos",i.value+"%")}b.classList.add("qs-ba-on");i.hidden=false;i.addEventListener("input",set);set()});
D.querySelectorAll("[data-qs-dismiss]").forEach(function(b){b.hidden=false;b.addEventListener("click",function(){var n=b.closest("[data-qalam-section]");if(n)n.remove()})});
var cs=[].slice.call(D.querySelectorAll("[data-qs-countdown]"));
function dg(s,a){return a?String(s).replace(/\d/g,function(d){return A[d]}):String(s)}
function tick(){var now=Date.now()/1000;cs=cs.filter(function(c){var left=Math.max(0,Math.floor(+c.getAttribute("data-qs-countdown")-now)),a=c.hasAttribute("data-qs-arabic"),s=c.closest(".qs-countdown");
if(left<=0){if(c.getAttribute("data-qs-expire")==="hide"){if(s)s.remove()}else{c.hidden=true;var m=s&&s.querySelector(".qs-countdown-done");if(m)m.hidden=false}return false}
var p={d:Math.floor(left/86400),h:Math.floor(left%86400/3600),m:Math.floor(left%3600/60),s:left%60};
Object.keys(p).forEach(function(k){var e=c.querySelector("[data-unit="+k+"]");if(e)e.textContent=dg(k==="d"?p[k]:("0"+p[k]).slice(-2),a)});return true});
if(cs.length)setTimeout(tick,1000-Date.now()%1000)}
tick()})();
</script>
