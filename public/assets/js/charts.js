(function (global) {
    'use strict';

    function colors() {
        var dark = document.documentElement.getAttribute('data-theme') === 'dark';
        return {
            grid: dark ? 'rgba(255,255,255,0.07)' : 'rgba(10,10,15,0.07)',
            text: dark ? '#86869E' : '#6C6C82',
            surface: dark ? '#0F0F16' : '#FFFFFF',
            empty: dark ? 'rgba(255,255,255,0.08)' : 'rgba(10,10,15,0.07)'
        };
    }

    function setupCanvas(canvas) {
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        var rect = canvas.parentElement.getBoundingClientRect();
        var w = Math.max(240, Math.floor(rect.width));
        var h = parseInt(canvas.getAttribute('height') || '250', 10);
        canvas.width = w * dpr;
        canvas.height = h * dpr;
        canvas.style.width = w + 'px';
        canvas.style.height = h + 'px';
        var ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);
        return { ctx: ctx, w: w, h: h };
    }

    function ensureTooltip(canvas) {
        var wrap = canvas.parentElement;
        var tip = wrap.querySelector('.adm-chart-tooltip');
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'adm-chart-tooltip';
            tip.hidden = true;
            wrap.appendChild(tip);
        }
        return tip;
    }

    function drawLineChart(canvas, labels, seriesList) {
        if (!canvas || !canvas.parentElement) return;
        var c = setupCanvas(canvas);
        var ctx = c.ctx, w = c.w, h = c.h;
        var pal = colors();
        var pad = { top: 18, right: 16, bottom: 28, left: 40 };
        var cw = w - pad.left - pad.right;
        var ch = h - pad.top - pad.bottom;

        var maxVal = 0;
        seriesList.forEach(function (s) {
            s.data.forEach(function (v) { if (v > maxVal) maxVal = v; });
        });
        if (maxVal === 0) maxVal = 4;
        var ticks = 4;
        var step = Math.ceil(maxVal / ticks);
        var yMax = step * ticks;

        function render(hoverIdx) {
            ctx.clearRect(0, 0, w, h);

            // Grid lines & Y labels
            ctx.font = '11px Inter, system-ui, sans-serif';
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';
            for (var t = 0; t <= ticks; t++) {
                var val = step * t;
                var y = pad.top + ch - (val / yMax) * ch;
                ctx.strokeStyle = pal.grid;
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(pad.left, y);
                ctx.lineTo(w - pad.right, y);
                ctx.stroke();

                ctx.fillStyle = pal.text;
                ctx.fillText(String(val), pad.left - 8, y);
            }

            var n = labels.length;
            if (n === 0) return;

            function xFor(i) {
                return n === 1 ? pad.left + cw / 2 : pad.left + (i / (n - 1)) * cw;
            }
            function yFor(v) {
                return pad.top + ch - (v / yMax) * ch;
            }

            // X labels (thin out automatically)
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            var maxLabels = Math.max(2, Math.floor(cw / 64));
            var labelEvery = Math.max(1, Math.ceil(n / maxLabels));
            for (var i = 0; i < n; i++) {
                if (i % labelEvery === 0 || i === n - 1) {
                    ctx.fillStyle = pal.text;
                    ctx.fillText(labels[i], xFor(i), h - 18);
                }
            }

            // Hover guide
            if (hoverIdx >= 0 && hoverIdx < n) {
                var hx = xFor(hoverIdx);
                ctx.strokeStyle = 'rgba(139,92,246,0.35)';
                ctx.setLineDash([4, 4]);
                ctx.beginPath();
                ctx.moveTo(hx, pad.top);
                ctx.lineTo(hx, pad.top + ch);
                ctx.stroke();
                ctx.setLineDash([]);
            }

            // Series areas & lines
            seriesList.forEach(function (s) {
                if (s.fill) {
                    var grad = ctx.createLinearGradient(0, pad.top, 0, pad.top + ch);
                    grad.addColorStop(0, s.fill);
                    grad.addColorStop(1, 'rgba(0,0,0,0)');
                    ctx.beginPath();
                    for (var i = 0; i < n; i++) {
                        var px = xFor(i), py = yFor(s.data[i] || 0);
                        if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
                    }
                    ctx.lineTo(xFor(n - 1), pad.top + ch);
                    ctx.lineTo(xFor(0), pad.top + ch);
                    ctx.closePath();
                    ctx.fillStyle = grad;
                    ctx.fill();
                }

                ctx.beginPath();
                ctx.strokeStyle = s.color;
                ctx.lineWidth = 2.2;
                ctx.lineJoin = 'round';
                ctx.lineCap = 'round';
                for (var j = 0; j < n; j++) {
                    var lx = xFor(j), ly = yFor(s.data[j] || 0);
                    if (j === 0) ctx.moveTo(lx, ly); else ctx.lineTo(lx, ly);
                }
                ctx.stroke();

                if (hoverIdx >= 0 && hoverIdx < n) {
                    var dx = xFor(hoverIdx), dy = yFor(s.data[hoverIdx] || 0);
                    ctx.beginPath();
                    ctx.arc(dx, dy, 4.5, 0, Math.PI * 2);
                    ctx.fillStyle = s.color;
                    ctx.fill();
                    ctx.strokeStyle = pal.surface;
                    ctx.lineWidth = 2;
                    ctx.stroke();
                } else if (n === 1) {
                    ctx.beginPath();
                    ctx.arc(xFor(0), yFor(s.data[0] || 0), 4, 0, Math.PI * 2);
                    ctx.fillStyle = s.color;
                    ctx.fill();
                }
            });
        }

        render(-1);

        var tip = ensureTooltip(canvas);
        canvas.onmousemove = function (ev) {
            var rect = canvas.getBoundingClientRect();
            var mx = ev.clientX - rect.left;
            var n = labels.length;
            if (n === 0) return;
            var idx = n === 1 ? 0 : Math.round(((mx - pad.left) / cw) * (n - 1));
            idx = Math.max(0, Math.min(n - 1, idx));
            render(idx);

            tip.textContent = '';
            var head = document.createElement('strong');
            head.textContent = labels[idx];
            tip.appendChild(head);
            seriesList.forEach(function (s) {
                var row = document.createElement('div');
                row.style.color = s.color;
                row.textContent = s.label + ': ' + (s.data[idx] || 0);
                tip.appendChild(row);
            });
            tip.hidden = false;
            var tx = Math.min(w - tip.offsetWidth - 10, Math.max(10, mx + 12));
            tip.style.left = tx + 'px';
            tip.style.top = '12px';
        };
        canvas.onmouseleave = function () {
            render(-1);
            tip.hidden = true;
        };
    }

    function drawGroupedBar(canvas, categories, groups) {
        if (!canvas || !canvas.parentElement) return;
        var c = setupCanvas(canvas);
        var ctx = c.ctx, w = c.w, h = c.h;
        var pal = colors();
        var pad = { top: 20, right: 16, bottom: 32, left: 36 };
        var cw = w - pad.left - pad.right;
        var ch = h - pad.top - pad.bottom;

        var maxVal = 0;
        groups.forEach(function (g) { g.data.forEach(function (v) { if (v > maxVal) maxVal = v; }); });
        if (maxVal === 0) maxVal = 4;
        var yMax = Math.ceil(maxVal / 4) * 4;

        ctx.font = '11px Inter, system-ui, sans-serif';
        ctx.textAlign = 'right';
        ctx.textBaseline = 'middle';
        for (var t = 0; t <= 4; t++) {
            var val = (yMax / 4) * t;
            var y = pad.top + ch - (val / yMax) * ch;
            ctx.strokeStyle = pal.grid;
            ctx.beginPath();
            ctx.moveTo(pad.left, y);
            ctx.lineTo(w - pad.right, y);
            ctx.stroke();
            ctx.fillStyle = pal.text;
            ctx.fillText(String(val), pad.left - 8, y);
        }

        var slotW = cw / Math.max(1, categories.length);
        var barW = Math.min(34, (slotW * 0.56) / groups.length);
        var gap = 6;

        categories.forEach(function (cat, ci) {
            var centerX = pad.left + slotW * ci + slotW / 2;
            var totalW = barW * groups.length + gap * (groups.length - 1);
            var startX = centerX - totalW / 2;

            groups.forEach(function (g, gi) {
                var v = g.data[ci] || 0;
                var bh = (v / yMax) * ch;
                var bx = startX + gi * (barW + gap);
                var by = pad.top + ch - bh;
                ctx.fillStyle = g.color;
                ctx.beginPath();
                if (ctx.roundRect) {
                    ctx.roundRect(bx, by, barW, bh, [6, 6, 0, 0]);
                } else {
                    ctx.rect(bx, by, barW, bh);
                }
                ctx.fill();

                if (v > 0) {
                    ctx.fillStyle = pal.text;
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'bottom';
                    ctx.fillText(String(v), bx + barW / 2, by - 4);
                }
            });

            ctx.fillStyle = pal.text;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            ctx.fillText(cat, centerX, h - 20);
        });
    }

    function drawDonut(canvas, items) {
        if (!canvas || !canvas.parentElement) return;
        var c = setupCanvas(canvas);
        var ctx = c.ctx, w = c.w, h = c.h;
        var pal = colors();
        var cx = w / 2, cy = h / 2;
        var r = Math.min(w, h) * 0.38;
        var thickness = Math.max(16, r * 0.34);
        var palette = ['#8B5CF6', '#EC4899', '#10B981', '#F59E0B', '#3B82F6', '#6366F1'];

        var total = items.reduce(function (acc, it) { return acc + (it.count || 0); }, 0);
        if (total === 0) {
            ctx.beginPath();
            ctx.arc(cx, cy, r, 0, Math.PI * 2);
            ctx.strokeStyle = pal.empty;
            ctx.lineWidth = thickness;
            ctx.stroke();
            return;
        }

        var angle = -Math.PI / 2;
        items.forEach(function (it, idx) {
            var slice = (it.count / total) * Math.PI * 2;
            ctx.beginPath();
            ctx.arc(cx, cy, r, angle, angle + slice);
            ctx.strokeStyle = palette[idx % palette.length];
            ctx.lineWidth = thickness;
            ctx.stroke();
            angle += slice;
        });

        ctx.fillStyle = pal.text;
        ctx.font = '700 18px "Plus Jakarta Sans", Inter, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(String(total), cx, cy - 6);
        ctx.font = '11px Inter, sans-serif';
        ctx.fillText('views', cx, cy + 12);
    }

    global.ReelZyCharts = {
        line: drawLineChart,
        groupedBar: drawGroupedBar,
        donut: drawDonut
    };
})(window);
