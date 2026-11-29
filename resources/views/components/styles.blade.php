<meta charset="utf-8">
<style>{!! pdfInlineCss() !!}</style>
<script>
    (function() {
        // Guard against running twice if this styles component is included more than once
        if (window.__arabicNumeralsInit) return;
        window.__arabicNumeralsInit = true;
        var western = [/0/g, /1/g, /2/g, /3/g, /4/g, /5/g, /6/g, /7/g, /8/g, /9/g];
        var eastern = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        function replaceNumbers(node) {
            if (node.nodeType === 3) {
                var val = node.nodeValue;
                if (val && /[0-9]/.test(val)) {
                    for (var i = 0; i < 10; i++) {
                        val = val.replace(western[i], eastern[i]);
                    }
                    node.nodeValue = val;
                }
            } else if (node.nodeType === 1) {
                var tag = node.tagName.toLowerCase();
                if (tag === 'script' || tag === 'style' || tag === 'link' || tag === 'svg') return;
                for (var j = 0; j < node.childNodes.length; j++) {
                    replaceNumbers(node.childNodes[j]);
                }
            }
        }
        var done = false;
        function run() {
            if (done || !document.body) return;
            done = true;
            replaceNumbers(document.body);
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', run);
        } else {
            run();
        }
        window.addEventListener('load', run);
    })();
</script>
