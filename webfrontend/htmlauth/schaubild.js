/* Gemeinsames Schaubild-Modul: Verhalten. Stammfassung Werkzeuge/gemeinsam/schaubild.js, in jeder Linie byte-gleich.
 * Ohne dieses Skript bleibt das Bild stehen und jeder Regler ist ein gewoehnliches Formular. */
(function () {
	'use strict';
	var wurzel = document.querySelector('.sb');
	if (!wurzel || !window.fetch || !window.AbortController) { return; }
	var inhalt = wurzel.querySelector('.sb-inhalt'), fort = wurzel.querySelector('.sb-weg'), texte = JSON.parse(wurzel.dataset.texte);
	var de = wurzel.dataset.sprache !== 'en', takt = Math.max(5, Math.min(60, +wurzel.dataset.takt || 10)) * 1000;
	var laeuft = false, zieht = null, offen = {}, warten = {}, lagen = {}, tipp = null, uhr = null;
	wurzel.classList.add('sb-js');

	function zahl(w, s) { return Number(w).toLocaleString(de ? 'de-DE' : 'en-US', { minimumFractionDigits: s, maximumFractionDigits: s }); }
	function mit(w, f) { return zahl(w, +f.dataset.stellen || 0) + (f.dataset.einheit ? '\u00a0' + f.dataset.einheit : ''); }
	function regler(id) { return inhalt.querySelector('[data-sb-regler="' + id + '"]'); }
	function feld(f) { return f.querySelector('[name=sb_wert]'); }
	function holen(url, wahl) {
		var ab = new AbortController(), t = setTimeout(function () { ab.abort(); }, wahl && wahl.method ? 45000 : 12000);
		wahl = wahl || {};
		wahl.signal = ab.signal; wahl.cache = 'no-store'; wahl.credentials = 'same-origin';
		return fetch(url, wahl).then(function (r) { clearTimeout(t); return r; }, function (e) { clearTimeout(t); throw e; });
	}

	/* ---- Auffrischen: nur im sichtbaren Fenster, nie zwei Abfragen zugleich, nie waehrend einer Bedienung ---- */
	function frisch() {
		if (laeuft || document.hidden || !inhalt.offsetParent || zieht) { return Promise.resolve(false); }
		laeuft = true;
		return holen('index.php?schaubild=stand').then(function (r) {
			if (!r.ok || r.headers.get('X-Schaubild') !== 'stand') { throw new Error(r.status); }
			return r.text();
		}).then(function (t) {
			if (zieht) { return false; }
			var neu = document.createElement('div');
			neu.innerHTML = t;
			tauschen(neu);
			fort.hidden = true;
			return true;
		}).catch(function () { fort.hidden = false; return false; }).then(function (x) { laeuft = false; return x; });
	}
	function tauschen(neu) {
		var alt = {}, reihe = [];
		inhalt.querySelectorAll('[data-sb-id]').forEach(function (t) { alt[t.dataset.sbId] = t; });
		neu.querySelectorAll('[data-sb-id]').forEach(function (t) { reihe.push(t.dataset.sbId); });
		if (reihe.join('|') !== Object.keys(alt).join('|')) {
			if (!inhalt.contains(document.activeElement)) { inhalt.innerHTML = neu.innerHTML; richten(inhalt); }
			return;
		}
		neu.querySelectorAll('[data-sb-id]').forEach(function (t) {
			var a = alt[t.dataset.sbId];
			t.querySelectorAll('[data-sb-regler]').forEach(function (f) { pruefeRueckmeldung(f); });
			if (a.matches('.sb-teil:hover') && tipp) { return; }
			if (!belegt(a)) { ersetzen(a, t); return; }
			t.querySelectorAll('[data-sb-regler]').forEach(function (f) {
				var g = regler(f.dataset.sbRegler);
				if (g && a.contains(g) && !belegt(g)) { ersetzen(g, f); }
			});
		});
		inhalt.querySelectorAll('[data-sb-regler][data-angefasst]').forEach(anzeige);
		var g = neu.querySelector('.sb-teile'), h = inhalt.querySelector('.sb-teile');
		if (g && h) { h.className = g.className; }
	}
	function belegt(a) { return a.matches('[data-angefasst], form:focus-within') || !!a.querySelector('[data-angefasst], form:focus-within'); }
	function ersetzen(a, t) {
		var roh = t.outerHTML;
		if (a.dataset.roh === undefined ? a.outerHTML === roh : a.dataset.roh === roh) { return; }
		a.replaceWith(t);
		t.dataset.roh = roh;
		richten(t);
	}
	function richten(b) {
		if (b.matches('[data-sb-regler]') && lagen[b.dataset.sbRegler]) { lage(b, lagen[b.dataset.sbRegler][0], lagen[b.dataset.sbRegler][1]); }
		b.querySelectorAll('[data-sb-offen]').forEach(function (d) { if (offen[d.dataset.sbOffen]) { d.open = true; } });
		b.querySelectorAll('[data-sb-regler]').forEach(function (f) { if (lagen[f.dataset.sbRegler]) { lage(f, lagen[f.dataset.sbRegler][0], lagen[f.dataset.sbRegler][1]); } });
	}
	wurzel.addEventListener('toggle', function (e) { if (e.target.dataset && e.target.dataset.sbOffen) { offen[e.target.dataset.sbOffen] = e.target.open; } }, true);

	/* ---- Lage eines Reglers ---- */
	function lage(f, art, text) {
		if (!f) { return; }
		if (art) { f.dataset.lage = art; lagen[f.dataset.sbRegler] = [art, text]; } else { delete f.dataset.lage; delete lagen[f.dataset.sbRegler]; }
		f.querySelector('.sb-status').textContent = text;
	}
	function pruefeRueckmeldung(neu) {
		var id = neu.dataset.sbRegler, w = warten[id], f = regler(id);
		if (!w || !f) { return; }
		var ist = neu.dataset.wert, gleich = ist !== '' && (ist === w.wert || (!isNaN(+ist) && !isNaN(+w.wert) && Math.abs(+ist - +w.wert) < 1e-6));
		if (gleich) { delete warten[id]; delete f.dataset.angefasst; lagen[id] = ['bestaetigt', texte.BESTAETIGT]; lage(f, 'bestaetigt', texte.BESTAETIGT); setTimeout(function () { if (lagen[id] && lagen[id][0] === 'bestaetigt') { lage(regler(id), '', ''); } }, 8000); }
		else if (Date.now() - w.ab > 60000) { delete warten[id]; delete f.dataset.angefasst; stelle(f, w.vorher); lage(f, 'fehler', texte.NICHT_BESTAETIGT); }
	}
	function stelle(f, w) { var x = feld(f); if (x && x.type === 'range' && w !== '') { x.value = w; anzeige(f); } }

	/* ---- Anzeige beim Ziehen: Zahl, Loxone-Zeile, Grenze im Bild, Rechnung ---- */
	function wertVon(f) { var x = feld(f); return x ? x.value : ''; }
	function anzeige(f) {
		var w = wertVon(f), o = f.querySelector('output'), x = feld(f), id = f.dataset.sbRegler;
		if (o && x && x.type === 'range') { o.textContent = mit(w, f); }
		f.querySelectorAll('[data-sb-muster]').forEach(function (c) {
			if (x && x.type !== 'text') { c.textContent = c.dataset.sbMuster.replace('{w}', c.dataset.sbMuster.indexOf('publish ') === 0 ? w : encodeURIComponent(w)); }
		});
		inhalt.querySelectorAll('.sb-grenze[data-sb-zieh="' + id + '"]').forEach(function (g) {
			var lo = +g.dataset.lo, hi = +g.dataset.hi;
			g.style.bottom = Math.max(0, Math.min(100, 100 * (w - lo) / (hi - lo))) + '%';
			g.querySelector('small span').textContent = mit(w, f);
			zaehle(g.closest('.sb-flaeche'), +w);
		});
		fenster(id, +w);
		wurzel.dispatchEvent(new CustomEvent('schaubild-wert', { bubbles: true, detail: { id: id, wert: w, formular: f } }));
	}
	function zaehle(fl, w) {
		if (!fl || !fl.dataset.sbZaehlen || isNaN(w)) { return; }
		var n = 0, m = 0, s = 0, unter = fl.dataset.sbZaehlen === 'unter', mahnt = fl.classList.contains('sb-mahnt');
		fl.querySelectorAll('li').forEach(function (l) {
			if (l.dataset.w === '') { return; }
			var x = +l.dataset.w, t = (unter ? x < w : x > w) || (x === w && !mahnt);
			m++;
			if (t !== mahnt) { n++; s += +l.dataset.w; }
			l.classList.toggle('sb-treffer', t);
			l.classList.toggle('sb-kein', !t);
		});
		var p = fl.closest('.sb-teil').querySelector('.sb-rechnung');
		if (p) { p.textContent = texte[(mahnt ? 'MAHNT' : 'ZAEHLEN') + (n ? '' : '_KEINE')].replace('{n}', n).replace('{m}', m).replace('{d}', n ? zahl(s / n, +fl.dataset.s) + (fl.dataset.e ? '\u00a0' + fl.dataset.e : '') : '–'); }
	}

	function fenster(id, w) {
		inhalt.querySelectorAll('[data-sb-fenster="' + id + '"]').forEach(function (fl) {
			var l = Array.prototype.slice.call(fl.querySelectorAll('li')), n = Math.max(1, Math.round(w / +fl.dataset.je)), a = -1, best = Infinity, i, j, s;
			for (i = +fl.dataset.ab; i + n <= l.length; i++) {
				for (s = 0, j = i; j < i + n; j++) { s += l[j].dataset.w === '' ? NaN : +l[j].dataset.w; }
				if (s / n < best - 1e-9) { best = s / n; a = i; }
			}
			l.forEach(function (x, k) { x.classList.toggle('sb-fenster', a >= 0 && k >= a && k < a + n); });
			fl.closest('.sb-teil').querySelector('.sb-fenstersatz').textContent = a < 0 ? texte.FENSTER_KEINS : texte.FENSTER.replace('{a}', l[a].dataset.n).replace('{d}', zahl(best, +fl.dataset.s) + (fl.dataset.e ? ' ' + fl.dataset.e : ''));
		});
	}

	/* ---- Probelauf und Senden ---- */
	function probe(f) {
		if (f.dataset.rechnen) { return; }
		clearTimeout(uhr);
		uhr = setTimeout(function () {
			var id = f.dataset.sbRegler;
			holen('index.php?schaubild=probe&sb_regler=' + encodeURIComponent(id) + '&sb_wert=' + encodeURIComponent(wertVon(f))).then(function (r) { return r.json(); }).then(function (a) {
				if (!warten[id]) { lage(f, '', a.text); }
			}).catch(function () { lage(f, 'fehler', texte.KEINE_ANTWORT); });
		}, 250);
	}
	function fragen(f) {
		if (!f.dataset.frage) { return Promise.resolve(true); }
		if (!window.HTMLDialogElement) { return Promise.resolve(window.confirm(f.dataset.frage)); }
		return new Promise(function (gut) {
			var d = document.createElement('dialog'), p = document.createElement('p'), k = document.createElement('div'), nein = document.createElement('button'), ja = document.createElement('button');
			p.textContent = f.dataset.frage;
			nein.textContent = texte.ABBRECHEN; ja.textContent = texte.AUSFUEHREN;
			nein.className = 'sb-knopf sb-leise'; ja.className = 'sb-knopf'; k.className = 'sb-knoepfe';
			nein.type = ja.type = 'button';
			nein.onclick = function () { d.close(''); }; ja.onclick = function () { d.close('ja'); };
			d.addEventListener('close', function () { var a = d.returnValue === 'ja'; d.remove(); gut(a); });
			k.append(nein, ja); d.append(p, k); wurzel.append(d); d.showModal(); nein.focus();
		});
	}
	function senden(f) {
		var id = f.dataset.sbRegler, w = wertVon(f), daten = new URLSearchParams(new FormData(f));
		if (warten[id]) { return; }
		fragen(f).then(function (ja) {
			if (!ja) { return; }
			daten.set('sb_tun', 'senden'); daten.set('sb_js', '1');
			if (f.dataset.frage) { daten.set('sb_ja', '1'); }
			warten[id] = { wert: w, vorher: f.dataset.wert, ab: Date.now() + 1e9 };
			lage(f, 'gesendet', texte.GESENDET);
			holen('index.php', { method: 'POST', body: daten }).then(function (r) {
				if (r.headers.get('X-Schaubild') !== 'antwort') { throw new Error('form'); }
				return r.json();
			}).then(function (a) {
				if (!a.ok) { delete warten[id]; delete f.dataset.angefasst; stelle(f, f.dataset.wert); lage(regler(id), 'fehler', a.text); frisch(); return; }
				if (!f.dataset.rueck) { delete warten[id]; delete f.dataset.angefasst; lage(regler(id), 'bestaetigt', a.text); frisch(); return; }
				warten[id].ab = Date.now();
				lage(regler(id), 'gesendet', a.text);
				nachsehen(id);
			}).catch(function () { delete warten[id]; delete f.dataset.angefasst; stelle(f, f.dataset.wert); lage(regler(id), 'fehler', texte.KEINE_ANTWORT); });
		});
	}
	function nachsehen(id) { setTimeout(function () { if (warten[id]) { frisch().then(function () { if (warten[id]) { nachsehen(id); } }); } }, 2000); }

	inhalt.addEventListener('input', function (e) {
		var f = e.target.closest('.sb-regler');
		if (!f || e.target.name !== 'sb_wert') { return; }
		f.dataset.angefasst = 1;
		if (lagen[f.dataset.sbRegler] && !warten[f.dataset.sbRegler]) { lage(f, '', ''); }
		anzeige(f);
		if (e.target.type !== 'text') { probe(f); }
	});
	inhalt.addEventListener('submit', function (e) {
		var f = e.target.closest('.sb-regler');
		if (!f || !e.submitter) { return; }
		e.preventDefault();
		if (e.submitter.value === 'probe') { probe(f); } else { senden(f); }
	});

	/* ---- Grenze im Bild ziehen; die Pfeiltasten gehoeren dem Schieberegler darunter ---- */
	inhalt.addEventListener('pointerdown', function (e) {
		var g = e.target.closest('.sb-grenze[data-sb-zieh]'), f = g && regler(g.dataset.sbZieh);
		if (!f || e.button) { return; }
		zieht = { g: g, f: f, fl: g.closest('.sb-flaeche') };
		g.setPointerCapture(e.pointerId);
		e.preventDefault();
	});
	inhalt.addEventListener('pointermove', function (e) {
		if (!zieht) { return; }
		var r = zieht.fl.getBoundingClientRect(), x = feld(zieht.f), lo = +zieht.g.dataset.lo, hi = +zieht.g.dataset.hi;
		x.value = lo + (hi - lo) * (1 - Math.max(0, Math.min(1, (e.clientY - r.top) / r.height)));
		x.dispatchEvent(new Event('input', { bubbles: true }));
	});
	['pointerup', 'pointercancel'].forEach(function (n) { inhalt.addEventListener(n, function () { zieht = null; }); });

	/* ---- Hinweis am Zeiger ---- */
	function zeigen(text, x, y) {
		if (!tipp) { tipp = document.createElement('div'); tipp.className = 'sb-tipp'; wurzel.append(tipp); }
		tipp.textContent = text;
		var b = tipp.getBoundingClientRect();
		tipp.style.left = Math.max(6, Math.min(window.innerWidth - b.width - 6, x + 14)) + 'px';
		tipp.style.top = (y - b.height - 12 < 6 ? y + 18 : y - b.height - 12) + 'px';
	}
	function weg() { if (tipp) { tipp.remove(); tipp = null; } var k = inhalt.querySelector('.sb-fadenkreuz'); if (k) { k.remove(); } }
	inhalt.addEventListener('pointermove', function (e) {
		if (zieht) { weg(); return; }
		var t = e.target.closest('[data-text]'), v = e.target.closest('[data-sb-verlauf]');
		if (t) { zeigen(t.dataset.text, e.clientX, e.clientY); return; }
		if (!v) { weg(); return; }
		var d = v.sbDaten || (v.sbDaten = JSON.parse(v.dataset.sbVerlauf)), r = v.getBoundingClientRect(), s = (d.bis - d.von) * (e.clientX - r.left) / r.width;
		var z = new Date((d.von + s) * 1000), zeilen = [(d.bis - d.von > 90000 ? z.toLocaleDateString(de ? 'de-DE' : 'en-GB', { weekday: 'short' }) + ' ' : '') + z.toLocaleTimeString(de ? 'de-DE' : 'en-GB', { hour: '2-digit', minute: '2-digit' })];
		d.r.forEach(function (q) {
			var n = null, ab = Infinity;
			q.p.forEach(function (p) { if (p[1] !== null && Math.abs(p[0] - s) < ab) { ab = Math.abs(p[0] - s); n = p[1]; } });
			zeilen.push((d.r.length > 1 ? q.n + ': ' : '') + (n === null || ab > (d.bis - d.von) / 20 ? '–' : zahl(n, d.s) + (d.e ? ' ' + d.e : '')));
		});
		zeigen(zeilen.join('\n'), e.clientX, e.clientY);
		var k = v.querySelector('.sb-fadenkreuz');
		if (!k) { k = document.createElement('span'); k.className = 'sb-fadenkreuz'; v.append(k); }
		k.style.left = e.clientX - r.left + 'px';
	});
	inhalt.addEventListener('pointerleave', weg);
	window.addEventListener('scroll', weg, { passive: true });

	richten(inhalt);
	setInterval(function () { frisch(); }, takt);
	document.addEventListener('visibilitychange', function () { frisch(); });
	document.querySelectorAll('.sm-tab, [data-ziel], [data-pane]').forEach(function (r) { r.addEventListener('click', function () { setTimeout(function () { frisch(); }, 0); }); });
})();
