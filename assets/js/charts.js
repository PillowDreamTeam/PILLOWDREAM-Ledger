/* ============================================================
   枕梦记账 · 轻量 SVG 图表（纯原生，无第三方依赖）
   ========================================================== */
(function () {
    'use strict';

    const NS = 'http://www.w3.org/2000/svg';
    const W = 720;

    function mk(tag, attrs, text) {
        const node = document.createElementNS(NS, tag);
        for (const k in attrs) node.setAttribute(k, attrs[k]);
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function short(v) {
        const n = Number(v);
        const abs = Math.abs(n);
        if (abs >= 100000000) return (n / 100000000).toFixed(1).replace(/\.0$/, '') + '亿';
        if (abs >= 10000) return (n / 10000).toFixed(abs >= 100000 ? 0 : 1).replace(/\.0$/, '') + '万';
        if (abs >= 1000) return Math.round(n).toLocaleString('zh-CN');
        return (abs < 10 ? n.toFixed(1).replace(/\.0$/, '') : Math.round(n).toString());
    }

    function niceMax(v) {
        if (v <= 0) return 100;
        const p = Math.pow(10, Math.floor(Math.log10(v)));
        const n = v / p;
        const m = n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10;
        return m * p;
    }

    function root(target, height) {
        target.innerHTML = '';
        const svg = mk('svg', {
            viewBox: '0 0 ' + W + ' ' + height,
            preserveAspectRatio: 'xMidYMid meet',
            role: 'img'
        });
        target.appendChild(svg);
        return svg;
    }

    function empty(target, text) {
        target.innerHTML = '<div class="chart-empty">' + (text || '暂无数据') + '</div>';
    }

    /* ---------------- 柱状图 ---------------- */
    function bar(target, cfg) {
        const labels = cfg.labels || [];
        const series = cfg.series || [];
        if (!labels.length) return empty(target, cfg.empty);

        const height = cfg.height || 250;
        const padL = 46, padR = 12, padT = 16, padB = 30;
        const plotW = W - padL - padR;
        const plotH = height - padT - padB;

        let max = 0;
        series.forEach(function (s) {
            s.values.forEach(function (v) { if (Number(v) > max) max = Number(v); });
        });
        if (max <= 0) return empty(target, cfg.empty);
        max = niceMax(max * 1.08);

        const svg = root(target, height);

        for (let i = 0; i <= 4; i++) {
            const y = padT + plotH - (plotH * i / 4);
            svg.appendChild(mk('line', {x1: padL, x2: W - padR, y1: y, y2: y, class: 'grid-line'}));
            svg.appendChild(mk('text', {x: padL - 8, y: y + 3.5, 'text-anchor': 'end', class: 'axis-text'}, short(max * i / 4)));
        }

        const n = labels.length;
        const groupW = plotW / n;
        const barW = Math.max(2, Math.min(18, groupW * 0.62 / Math.max(1, series.length)));
        const gap = 2;

        labels.forEach(function (label, i) {
            const gx = padL + groupW * i + groupW / 2;
            series.forEach(function (s, si) {
                const v = Number(s.values[i] || 0);
                const h = max > 0 ? Math.max(v > 0 ? 2 : 0, plotH * v / max) : 0;
                const x = gx - (series.length * barW + (series.length - 1) * gap) / 2 + si * (barW + gap);
                const rect = mk('rect', {
                    x: x.toFixed(1), y: (padT + plotH - h).toFixed(1),
                    width: barW.toFixed(1), height: h.toFixed(1),
                    rx: Math.min(2.5, barW / 2),
                    fill: 'var(--ink)',
                    opacity: s.opacity !== undefined ? s.opacity : (si === 0 ? 1 : 0.32)
                });
                rect.appendChild(mk('title', {}, label + ' · ' + s.name + '：' + v.toFixed(2)));
                svg.appendChild(rect);
            });

            const step = Math.ceil(n / 12);
            if (i % step === 0) {
                svg.appendChild(mk('text', {
                    x: gx, y: height - 10, 'text-anchor': 'middle', class: 'axis-text'
                }, label));
            }
        });
        return svg;
    }

    /* ---------------- 折线 / 面积图 ---------------- */
    function line(target, cfg) {
        const labels = cfg.labels || [];
        const series = cfg.series || [];
        if (!labels.length) return empty(target, cfg.empty);

        const height = cfg.height || 250;
        const padL = 46, padR = 12, padT = 16, padB = 30;
        const plotW = W - padL - padR;
        const plotH = height - padT - padB;

        let max = 0;
        series.forEach(function (s) {
            s.values.forEach(function (v) { if (Number(v) > max) max = Number(v); });
        });
        if (max <= 0) return empty(target, cfg.empty);
        max = niceMax(max * 1.08);

        const svg = root(target, height);
        for (let i = 0; i <= 4; i++) {
            const y = padT + plotH - (plotH * i / 4);
            svg.appendChild(mk('line', {x1: padL, x2: W - padR, y1: y, y2: y, class: 'grid-line'}));
            svg.appendChild(mk('text', {x: padL - 8, y: y + 3.5, 'text-anchor': 'end', class: 'axis-text'}, short(max * i / 4)));
        }

        const n = labels.length;
        const stepX = n > 1 ? plotW / (n - 1) : 0;
        const xOf = function (i) { return padL + stepX * i; };
        const yOf = function (v) { return padT + plotH - (max > 0 ? plotH * Number(v) / max : 0); };

        series.forEach(function (s, si) {
            const pts = s.values.map(function (v, i) { return [xOf(i), yOf(v)]; });
            const d = pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1); }).join(' ');
            if (si === 0 && cfg.area !== false) {
                const area = d + ' L' + xOf(n - 1).toFixed(1) + ' ' + (padT + plotH) + ' L' + padL + ' ' + (padT + plotH) + ' Z';
                svg.appendChild(mk('path', {d: area, fill: 'var(--ink)', opacity: 0.06}));
            }
            svg.appendChild(mk('path', {
                d: d, fill: 'none', stroke: 'var(--ink)',
                'stroke-width': si === 0 ? 1.8 : 1.2,
                'stroke-dasharray': si === 0 ? 'none' : '4 4',
                'stroke-linecap': 'round', 'stroke-linejoin': 'round',
                opacity: si === 0 ? 1 : 0.45
            }));
        });

        if (n <= 16) {
            series.forEach(function (s, si) {
                s.values.forEach(function (v, i) {
                    const c = mk('circle', {
                        cx: xOf(i), cy: yOf(v), r: 2.6,
                        fill: 'var(--panel)', stroke: 'var(--ink)', 'stroke-width': 1.4,
                        opacity: si === 0 ? 1 : 0.5
                    });
                    c.appendChild(mk('title', {}, labels[i] + ' · ' + s.name + '：' + Number(v).toFixed(2)));
                    svg.appendChild(c);
                });
            });
        }

        const step = Math.ceil(n / 12);
        labels.forEach(function (label, i) {
            if (i % step === 0) {
                svg.appendChild(mk('text', {
                    x: xOf(i), y: height - 10,
                    'text-anchor': i === 0 ? 'start' : (i === n - 1 ? 'end' : 'middle'),
                    class: 'axis-text'
                }, label));
            }
        });
        return svg;
    }

    /* ---------------- 环形图 ---------------- */
    function donut(target, cfg) {
        const all = (cfg.items || []).filter(function (i) { return Number(i.value) > 0; });
        const total = all.reduce(function (s, i) { return s + Number(i.value); }, 0);
        if (!all.length || total <= 0) return empty(target, cfg.empty);
        let items = all.slice(0, 6);
        if (all.length > 6) {
            const rest = all.slice(6).reduce(function (s, i) { return s + Number(i.value); }, 0);
            if (rest > 0) items = items.concat([{name: '其他', value: rest}]);
        }

        const size = 190;
        const r = 66;
        const stroke = 20;
        const c = 2 * Math.PI * r;
        target.innerHTML = '';
        const svg = mk('svg', {viewBox: '0 0 ' + size + ' ' + size, role: 'img'});
        const g = mk('g', {transform: 'rotate(-90 ' + (size / 2) + ' ' + (size / 2) + ')'});
        svg.appendChild(g);

        let offset = 0;
        items.forEach(function (item, i) {
            const frac = Number(item.value) / total;
            const dash = Math.max(0, c * frac - 2.5);
            const circle = mk('circle', {
                cx: size / 2, cy: size / 2, r: r,
                fill: 'none', stroke: 'var(--ink)', 'stroke-width': stroke,
                'stroke-dasharray': dash.toFixed(2) + ' ' + (c - dash).toFixed(2),
                'stroke-dashoffset': (-offset).toFixed(2),
                'stroke-linecap': 'butt',
                opacity: Math.max(0.18, 1 - i * 0.14)
            });
            circle.appendChild(mk('title', {}, item.name + '：' + Number(item.value).toFixed(2) + '（' + (frac * 100).toFixed(1) + '%）'));
            g.appendChild(circle);
            offset += c * frac;
        });

        svg.appendChild(mk('text', {
            x: size / 2, y: size / 2 - 3, 'text-anchor': 'middle',
            style: 'font-size:11px;fill:var(--ink-3)'
        }, cfg.centerLabel || '合计'));
        svg.appendChild(mk('text', {
            x: size / 2, y: size / 2 + 17, 'text-anchor': 'middle',
            style: 'font-size:15px;font-weight:600;fill:var(--ink)'
        }, short(total)));
        target.appendChild(svg);
        return svg;
    }

    /* ---------------- 迷你趋势 ---------------- */
    function spark(target, values) {
        const vals = (values || []).map(Number);
        if (!vals.length) { target.innerHTML = ''; return; }
        const h = 40, w = 120;
        const max = Math.max.apply(null, vals.concat([0]));
        const min = Math.min.apply(null, vals.concat([0]));
        const span = max - min || 1;
        const pts = vals.map(function (v, i) {
            return [
                (w / Math.max(1, vals.length - 1)) * i,
                h - 4 - ((v - min) / span) * (h - 8)
            ];
        });
        const d = pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1); }).join(' ');
        target.innerHTML = '';
        const svg = mk('svg', {viewBox: '0 0 ' + w + ' ' + h, preserveAspectRatio: 'none'});
        svg.appendChild(mk('path', {d: d + ' L' + w + ' ' + h + ' L0 ' + h + ' Z', fill: 'var(--ink)', opacity: 0.07}));
        svg.appendChild(mk('path', {d: d, fill: 'none', stroke: 'var(--ink)', 'stroke-width': 1.4}));
        target.appendChild(svg);
    }

    const Charts = {bar: bar, line: line, donut: donut, spark: spark, short: short};
    window.Charts = Charts;

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-chart]').forEach(function (node) {
            let cfg = {};
            try { cfg = JSON.parse(node.dataset.config || '{}'); } catch (e) { cfg = {}; }
            const type = node.dataset.chart;
            if (type === 'donut') donut(node, cfg);
            else if (type === 'line') line(node, cfg);
            else if (type === 'bar') bar(node, cfg);
            else if (type === 'spark') spark(node, cfg.values || []);
        });
    });
})();
