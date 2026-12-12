<style id="qalam-visual-frame-css">
#qalam-visual-outline,#qalam-visual-hover{position:fixed;pointer-events:none;z-index:2147483646;display:none;border-radius:6px}
#qalam-visual-outline{outline:3px solid #0a8a9c;outline-offset:2px;background:rgba(10,138,156,.06)}
#qalam-visual-hover{outline:2px dashed #0a8a9c;outline-offset:2px}
</style>
<script nonce="{{ \App\Core\Security\Csp::nonce() }}" id="qalam-visual-frame-js">
(function () {
    if (window.parent === window) return;
    var origin = window.location.origin, owners = new Map(), ranges = [], selected = null, hover = null, queued = false;
    function collect() {
        owners = new Map();
        ranges = [];
        var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_COMMENT), comment;
        while ((comment = walker.nextNode())) {
            var match = /^qalam:visual-start (\d+)$/.exec(comment.data.trim());
            if (!match) continue;
            var index = parseInt(match[1], 10), elements = [], node = comment.nextSibling;
            while (node && !(node.nodeType === 8 && node.data.trim() === 'qalam:visual-end ' + index)) {
                if (node.nodeType === 1) { elements.push(node); owners.set(node, index); }
                node = node.nextSibling;
            }
            ranges[index] = elements;
        }
    }
    function owner(element) {
        while (element && element !== document.body) {
            if (owners.has(element)) return owners.get(element);
            element = element.parentElement;
        }
        return null;
    }
    function bounds(index) {
        var box = null;
        (ranges[index] || []).forEach(function (element) {
            var r = element.getBoundingClientRect();
            if (!r.width && !r.height) return;
            box = box ? { top: Math.min(box.top, r.top), left: Math.min(box.left, r.left), right: Math.max(box.right, r.right), bottom: Math.max(box.bottom, r.bottom) } : { top: r.top, left: r.left, right: r.right, bottom: r.bottom };
        });
        return box;
    }
    function marker(id) {
        var element = document.getElementById(id);
        if (!element) {
            element = document.createElement('div');
            element.id = id;
            element.setAttribute('aria-hidden', 'true');
            document.body.appendChild(element);
        }
        return element;
    }
    function place(id, index) {
        var element = marker(id), box = index === null ? null : bounds(index);
        if (!box) { element.style.display = 'none'; return; }
        element.style.display = 'block';
        element.style.top = box.top + 'px';
        element.style.left = box.left + 'px';
        element.style.width = (box.right - box.left) + 'px';
        element.style.height = (box.bottom - box.top) + 'px';
    }
    function draw() {
        queued = false;
        place('qalam-visual-outline', selected);
        place('qalam-visual-hover', hover !== selected ? hover : null);
    }
    function schedule() {
        if (queued) return;
        queued = true;
        window.requestAnimationFrame(draw);
    }
    function send(message) {
        message.source = 'qalam-visual-frame';
        window.parent.postMessage(message, origin);
    }
    document.addEventListener('click', function (event) {
        if (event.target.closest && event.target.closest('a[href],button[type=submit],input[type=submit]')) event.preventDefault();
        var index = owner(event.target);
        if (index === null) return;
        selected = index;
        schedule();
        send({ type: 'select', index: index });
    }, true);
    document.addEventListener('submit', function (event) { event.preventDefault(); }, true);
    document.addEventListener('mouseover', function (event) {
        var index = owner(event.target);
        if (index !== hover) { hover = index; schedule(); }
    }, true);
    document.documentElement.addEventListener('mouseleave', function () { hover = null; schedule(); });
    window.addEventListener('scroll', function () { schedule(); send({ type: 'scrolled', y: window.scrollY }); }, { passive: true });
    window.addEventListener('resize', schedule);
    window.addEventListener('load', schedule);
    window.addEventListener('message', function (event) {
        if (event.origin !== origin || event.source !== window.parent || !event.data || event.data.source !== 'qalam-visual') return;
        if (event.data.type === 'scroll') window.scrollTo(0, Number(event.data.y) || 0);
        if (event.data.type === 'highlight') {
            selected = Number.isInteger(event.data.index) ? event.data.index : null;
            schedule();
            var first = selected === null ? null : (ranges[selected] || [])[0];
            if (event.data.reveal && first) first.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
    });
    if (window.ResizeObserver) new ResizeObserver(schedule).observe(document.body);
    collect();
    schedule();
    send({ type: 'ready', count: ranges.length });
})();
</script>
