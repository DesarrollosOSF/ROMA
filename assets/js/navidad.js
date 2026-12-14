/**
 * Modo Navideño - Sistema ROMA
 * Nieve cayendo (canvas), luces navideñas parpadeantes y botón para activar/desactivar.
 * La preferencia se guarda en el navegador (localStorage, clave "roma_navidad").
 * Este archivo se carga en el <head> para aplicar la clase "navidad" sin parpadeos.
 */
(function () {
    'use strict';

    var KEY = 'roma_navidad';
    var root = document.documentElement;
    var reducirMovimiento = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function estaActivo() {
        try { return localStorage.getItem(KEY) !== 'off'; } catch (e) { return true; }
    }
    function guardar(activo) {
        try { localStorage.setItem(KEY, activo ? 'on' : 'off'); } catch (e) { /* modo privado */ }
    }

    // Aplicar de inmediato (antes de pintar) para evitar parpadeo
    if (estaActivo()) { root.classList.add('navidad'); }

    /* ---------------- NIEVE ---------------- */
    var canvas, ctx, copos = [], rafId = null, ancho = 0, alto = 0, dpr = 1;

    function crearCopo(inicial) {
        var r = Math.random() * 3 + 1.2;
        return {
            x: Math.random() * ancho,
            y: inicial ? Math.random() * alto : -10,
            r: r,
            vy: r * 0.28 + Math.random() * 0.6,   // más grandes = más rápidos (efecto de profundidad)
            amp: Math.random() * 18 + 4,
            fase: Math.random() * Math.PI * 2,
            vf: Math.random() * 0.012 + 0.004
        };
    }

    function ajustarCanvas() {
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        ancho = window.innerWidth;
        alto = window.innerHeight;
        canvas.width = ancho * dpr;
        canvas.height = alto * dpr;
        canvas.style.width = ancho + 'px';
        canvas.style.height = alto + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        var objetivo = Math.min(130, Math.max(35, Math.round(ancho / 11)));
        while (copos.length < objetivo) { copos.push(crearCopo(true)); }
        if (copos.length > objetivo) { copos.length = objetivo; }
    }

    function dibujar() {
        ctx.clearRect(0, 0, ancho, alto);
        for (var i = 0; i < copos.length; i++) {
            var c = copos[i];
            c.fase += c.vf;
            c.y += c.vy;
            var x = c.x + Math.sin(c.fase) * c.amp;
            if (c.y > alto + 10) { copos[i] = crearCopo(false); continue; }
            // Halo azulado (para que se vea sobre fondos claros) + núcleo blanco
            ctx.beginPath();
            ctx.fillStyle = 'rgba(147,180,222,0.45)';
            ctx.arc(x, c.y, c.r + 1.2, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.fillStyle = 'rgba(255,255,255,0.97)';
            ctx.arc(x, c.y, c.r, 0, Math.PI * 2);
            ctx.fill();
        }
        rafId = requestAnimationFrame(dibujar);
    }

    function iniciarNieve() {
        if (canvas) { return; }
        canvas = document.createElement('canvas');
        canvas.className = 'navidad-nieve';
        canvas.setAttribute('aria-hidden', 'true');
        document.body.appendChild(canvas);
        ctx = canvas.getContext('2d');
        ajustarCanvas();
        if (reducirMovimiento) {
            // Sin animación: una sola captura estática de copos
            dibujarEstatico();
        } else {
            rafId = requestAnimationFrame(dibujar);
        }
    }

    function dibujarEstatico() {
        dibujar();
        cancelAnimationFrame(rafId);
        rafId = null;
    }

    function detenerNieve() {
        if (rafId) { cancelAnimationFrame(rafId); rafId = null; }
        if (canvas && canvas.parentNode) { canvas.parentNode.removeChild(canvas); }
        canvas = ctx = null;
        copos = [];
    }

    /* ---------------- LUCES ---------------- */
    var luces;
    var COLORES = ['#ef4444', '#facc15', '#22c55e', '#38bdf8', '#f472b6'];

    function construirLuces() {
        if (!luces) { return; }
        luces.innerHTML = '';
        var separacion = window.innerWidth < 600 ? 34 : 44;
        var cantidad = Math.ceil(window.innerWidth / separacion) + 1;
        for (var i = 0; i < cantidad; i++) {
            var b = document.createElement('span');
            b.className = 'navidad-bombillo';
            var color = COLORES[i % COLORES.length];
            b.style.left = (i * separacion) + 'px';
            b.style.setProperty('--luz', color);
            b.style.animationDelay = ((i % 5) * 0.35) + 's';
            b.style.marginTop = (i % 2 ? 4 : 0) + 'px'; // el cable "cuelga" en zigzag
            luces.appendChild(b);
        }
    }

    function iniciarLuces() {
        if (luces) { return; }
        luces = document.createElement('div');
        luces.className = 'navidad-luces';
        luces.setAttribute('aria-hidden', 'true');
        document.body.appendChild(luces);
        construirLuces();
    }

    function quitarLuces() {
        if (luces && luces.parentNode) { luces.parentNode.removeChild(luces); }
        luces = null;
    }

    /* ---------------- LOGIN: saludo ---------------- */
    function saludoLogin(activo) {
        var cab = document.querySelector('.login-header');
        if (!cab) { return; }
        var previo = cab.querySelector('.navidad-saludo');
        if (activo && !previo) {
            var s = document.createElement('div');
            s.className = 'navidad-saludo';
            s.innerHTML = '🎄 ¡Feliz Navidad! 🎁';
            cab.insertBefore(s, cab.firstChild);
        } else if (!activo && previo) {
            previo.parentNode.removeChild(previo);
        }
    }

    /* ---------------- BOTÓN ---------------- */
    var boton;

    function textoBoton(activo) {
        boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
        boton.title = activo ? 'Desactivar' : 'Activar';
        boton.innerHTML = '<span class="navidad-toggle-icono">' + (activo ? '🎄' : '🌲') + '</span>'
                          ;
    }

    function aplicar(activo) {
        root.classList.toggle('navidad', activo);
        if (activo) { iniciarLuces(); iniciarNieve(); } else { quitarLuces(); detenerNieve(); }
        saludoLogin(activo);
        if (boton) { textoBoton(activo); }
    }

    function crearBoton() {
        boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'navidad-toggle';
        boton.addEventListener('click', function () {
            var nuevo = !root.classList.contains('navidad');
            guardar(nuevo);
            aplicar(nuevo);
        });
        document.body.appendChild(boton);
        textoBoton(root.classList.contains('navidad'));
    }

    function init() {
        crearBoton();
        aplicar(estaActivo());

        var t;
        window.addEventListener('resize', function () {
            clearTimeout(t);
            t = setTimeout(function () {
                if (canvas) { ajustarCanvas(); }
                if (luces) { construirLuces(); }
            }, 150);
        });

        // Ahorrar batería: pausar la nieve cuando la pestaña no está visible
        document.addEventListener('visibilitychange', function () {
            if (!canvas || reducirMovimiento) { return; }
            if (document.hidden) {
                if (rafId) { cancelAnimationFrame(rafId); rafId = null; }
            } else if (!rafId) {
                rafId = requestAnimationFrame(dibujar);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
