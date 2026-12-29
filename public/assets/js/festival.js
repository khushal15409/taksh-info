/* The festival animation of the app (snow, petals, kites, sparks...) drawn on one canvas over the page. It never takes a tap, stops while
   the tab is hidden, and is not started for visitors who asked for less motion. The effect and colours come from the script tag. */
(() => {
    const { effect, colors } = document.currentScript.dataset;
    if (matchMedia("(prefers-reduced-motion: reduce)").matches) return;

    const TAU = Math.PI * 2, rand = (a, b) => a + Math.random() * (b - a), pick = list => list[Math.floor(Math.random() * list.length)];
    const palette = colors.split(",");
    const TRICOLOUR = ["#FF9933", "#FFFFFF", "#138808"], POWDER = ["#EC4899", "#F59E0B", "#22C55E", "#3B82F6", "#A855F7"];

    const shapes = {
        dot(c, p) { c.beginPath(); c.arc(0, 0, p.size, 0, TAU); c.fill(); },
        paper(c, p) { c.fillRect(-p.size, -p.size / 2, p.size * 2, p.size); },
        petal(c, p) { c.beginPath(); c.ellipse(0, 0, p.size * 1.5, p.size * .75, 0, 0, TAU); c.fill(); },
        star(c, p) { const s = p.size; c.beginPath(); c.moveTo(0, -s * 2); c.quadraticCurveTo(0, 0, s * 2, 0); c.quadraticCurveTo(0, 0, 0, s * 2); c.quadraticCurveTo(0, 0, -s * 2, 0); c.quadraticCurveTo(0, 0, 0, -s * 2); c.fill(); },
        heart(c, p) { const s = p.size; c.beginPath(); c.moveTo(0, s); c.bezierCurveTo(-s * 2, -s * .4, -s * .8, -s * 1.8, 0, -s * .6); c.bezierCurveTo(s * .8, -s * 1.8, s * 2, -s * .4, 0, s); c.fill(); },
        kite(c, p) {
            const s = p.size;
            c.beginPath(); c.moveTo(0, -s); c.lineTo(s * .8, 0); c.lineTo(0, s); c.lineTo(-s * .8, 0); c.closePath(); c.fill();
            c.strokeStyle = "rgba(0,0,0,.25)"; c.beginPath(); c.moveTo(0, -s); c.lineTo(0, s); c.quadraticCurveTo(s * .6, s * 1.8, -s * .2, s * 2.8); c.stroke();
        },
    };

    // vy: down (+) or up (-) in pixels a second; twinkle: stays put and fades in and out
    const EFFECTS = {
        confetti: { shape: "paper", count: 34, size: [3, 5], vy: [35, 75], spin: 3, colors: palette },
        tricolour: { shape: "paper", count: 34, size: [3, 5], vy: [35, 75], spin: 3, colors: TRICOLOUR, outline: true },
        petals: { shape: "petal", count: 26, size: [4, 6], vy: [25, 50], spin: 1.2, colors: [palette[1], palette[2], "#FB923C"] },
        snow: { shape: "dot", count: 46, size: [1.5, 3.5], vy: [18, 45], spin: 0, colors: ["#FFFFFF"], outline: true },
        hearts: { shape: "heart", count: 18, size: [5, 9], vy: [-40, -20], spin: .3, colors: [palette[1], "#FB7185", palette[2]] },
        sparks: { shape: "dot", count: 30, size: [1.5, 3], vy: [-60, -25], spin: 0, colors: [palette[1], palette[2], "#FBBF24"] },
        stars: { shape: "star", count: 24, size: [2, 4], vy: [0, 0], spin: 0, twinkle: true, colors: [palette[1], "#FBBF24"] },
        powder: { shape: "dot", count: 12, size: [30, 70], vy: [-12, 12], spin: 0, twinkle: true, blur: true, colors: POWDER },
        kites: { shape: "kite", count: 8, size: [12, 20], vy: [-14, -6], spin: 0, sway: 40, colors: [palette[0], palette[1], palette[2], "#EF4444"] },
    };
    const e = EFFECTS[effect];
    if (!e) return;

    const canvas = document.createElement("canvas"), c = canvas.getContext("2d");
    canvas.className = "festival-canvas";
    canvas.setAttribute("aria-hidden", "true");
    document.body.appendChild(canvas);

    let w = 0, h = 0, last = 0, frame = null;
    const resize = () => {
        const ratio = Math.min(devicePixelRatio || 1, 2);
        w = innerWidth; h = innerHeight;
        canvas.width = w * ratio; canvas.height = h * ratio;
        c.setTransform(ratio, 0, 0, ratio, 0, 0);
    };
    const make = () => ({ x: rand(0, w), y: rand(0, h), size: rand(...e.size), vy: rand(...e.vy), angle: e.shape === "kite" ? rand(-.4, .4) : rand(0, TAU), spin: rand(-e.spin, e.spin), phase: rand(0, TAU), color: pick(e.colors) });

    resize();
    const particles = Array.from({ length: w < 640 ? Math.ceil(e.count * .6) : e.count }, make);

    function draw(now) {
        const dt = Math.min((now - last) / 1000, .05); last = now;
        c.clearRect(0, 0, w, h);
        for (const p of particles) {
            p.phase += dt; p.y += p.vy * dt; p.angle += p.spin * dt;
            const edge = p.size * 3;
            if (p.y > h + edge) p.y = -edge; else if (p.y < -edge) p.y = h + edge;
            const fade = e.twinkle ? .5 + .5 * Math.sin(p.phase) : 1;
            c.save();
            c.translate(p.x + Math.sin(p.phase) * (e.sway || 14), p.y);
            c.rotate(p.angle);
            c.globalAlpha = (e.blur ? .12 : .75) * fade;
            c.fillStyle = p.color;
            if (e.outline) { c.shadowColor = "rgba(15,23,42,.35)"; c.shadowBlur = 2; }
            shapes[e.shape](c, p);
            c.restore();
        }
        frame = requestAnimationFrame(draw);
    }
    const start = () => { if (frame === null) { last = performance.now(); frame = requestAnimationFrame(draw); } };
    const stop = () => { cancelAnimationFrame(frame); frame = null; };

    addEventListener("resize", resize, { passive: true });
    document.addEventListener("visibilitychange", () => (document.hidden ? stop() : start()));
    start();
})();
