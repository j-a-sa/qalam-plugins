<script nonce="{{ \App\Core\Security\Csp::nonce() }}" id="qalam-sections-anim-js">
(function(){var D=document,W=window,els=[].slice.call(D.querySelectorAll(".qs-anim"));
if(!els.length||!("IntersectionObserver" in W)||(W.matchMedia&&W.matchMedia("(prefers-reduced-motion: reduce)").matches))return;
var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add("qs-in");io.unobserve(e.target)}})},{rootMargin:"0px 0px -8% 0px",threshold:0});
els.forEach(function(el){if(getComputedStyle(el).direction==="rtl")el.classList.add("qs-anim-rtl");io.observe(el)});
D.documentElement.classList.add("qs-anim-on")})();
</script>
