/* beschriftung.js 1.0.0 - verbindet jede Beschriftung mit ihrem Feld. Gemeinsames Modul, in jeder Linie byte-gleich. */
(function () {
	'use strict';
	var FELD = 'input:not([type=hidden]):not([type=submit]):not([type=button]):not([type=reset]):not([type=image]),select,textarea';
	var nr = 0;

	function text(k) {
		var t = '', i, n;
		if (!k) { return ''; }
		if (k.nodeType === 3) { return k.nodeValue.replace(/\s+/g, ' ').trim(); }
		if (k.nodeType !== 1 || /^(SCRIPT|STYLE|SELECT|TEXTAREA|BUTTON|OPTION|DATALIST)$/.test(k.tagName)) { return ''; }
		for (i = 0; i < k.childNodes.length; i++) {
			n = text(k.childNodes[i]);
			if (n) { t += (t ? ' ' : '') + n; }
		}
		return t;
	}

	function hatFeld(k) {
		return k.nodeType === 1 && (k.matches(FELD) || k.querySelector(FELD) !== null);
	}

	function benannt(f) {
		return (f.labels && f.labels.length > 0) || f.getAttribute('aria-label') || f.getAttribute('aria-labelledby') || f.title;
	}

	function kurz(t) {
		t = t.replace(/^[\s:,;\u2013\u2014-]+|[\s:,;\u2013\u2014-]+$/g, '');
		return t.length > 120 ? t.slice(0, 117).trim() + '...' : t;
	}

	/* Was unmittelbar vor dem Feld steht, bis zum vorigen Feld: eine freie Beschriftung oder Text. */
	function davor(f, grenze) {
		var k = f, v, t = '', l;
		while (k && k !== grenze && k.parentNode) {
			for (v = k.previousSibling; v; v = v.previousSibling) {
				if (hatFeld(v)) { return { text: t }; }
				l = v.nodeType === 1 ? (v.tagName === 'LABEL' ? v : v.querySelector('label')) : null;
				if (l && (!l.htmlFor || !document.getElementById(l.htmlFor))) { return { label: l, text: text(l) }; }
				t = text(v) + (t ? ' ' + t : '');
				if (/^H[1-6]$/.test(v.tagName || '')) { return { text: t }; }
			}
			if (t) { return { text: t }; }
			k = k.parentNode;
			if (k.matches && k.matches('td,th,form,fieldset,.sm-seite,.sm-pane,.sm-wrap')) { break; }
		}
		return { text: t };
	}

	function spalte(zelle) {
		var i = 0, v;
		for (v = zelle.previousElementSibling; v; v = v.previousElementSibling) { i += v.colSpan || 1; }
		return i;
	}

	function tabelle(f, zelle) {
		var zeile = zelle.parentNode, tab = zelle.closest('table'), s = spalte(zelle), kopf = '', reihe = '', i, z, n;
		var kz = tab && tab.rows.length ? tab.rows[0] : null;
		if (kz && kz !== zeile && kz.querySelector('th')) {
			for (i = 0, n = 0; i < kz.cells.length; i++) {
				n += kz.cells[i].colSpan || 1;
				if (n > s) { kopf = text(kz.cells[i]); break; }
			}
		}
		for (i = 0; i < zeile.cells.length; i++) {
			z = zeile.cells[i];
			if (z === zelle) { break; }
			if (!hatFeld(z) && text(z)) { reihe = text(z); break; }
			if (hatFeld(z) && z.querySelector('input[type=text]') && z.querySelector('input[type=text]').value) {
				reihe = z.querySelector('input[type=text]').value; break;
			}
		}
		for (i = zelle.cellIndex + 1; !reihe && !kopf && i < zeile.cells.length; i++) { reihe = text(zeile.cells[i]); }
		if (!reihe && kopf) { reihe = String(zeile.rowIndex); }
		return [kopf, reihe].filter(Boolean).map(kurz).join(' - ');
	}

	/* Zweites und drittes Feld unter derselben Beschriftung: deren Text mit laufender Nummer. */
	function nachbar(f) {
		var k = f.closest('label') || f.closest('.sm-feld,td,th,p,form'), l, i, t;
		if (!k) { return ''; }
		l = k.querySelectorAll(FELD);
		for (i = 0; i < l.length && l[i] !== f; i++) {
			t = t || (k.tagName === 'LABEL' ? text(k) : (l[i].labels && l[i].labels[0] ? text(l[i].labels[0]) : l[i].getAttribute('aria-label')));
		}
		return t ? kurz(t) + ' (' + (i + 1) + ')' : '';
	}

	function benennen(f) {
		var zelle, d, t = '', g, n;
		if (benannt(f)) { return; }
		zelle = f.closest('td,th');
		d = davor(f, zelle || document.body);
		if (d.label) {
			if (!f.id) { do { nr++; } while (document.getElementById('sb-feld-' + nr)); f.id = 'sb-feld-' + nr; }
			d.label.htmlFor = f.id;
			return;
		}
		if (zelle) {
			t = tabelle(f, zelle);
			if (d.text) { t += (t ? ': ' : '') + kurz(d.text); }
		} else if (/^(checkbox|radio)$/.test(f.type)) {
			for (n = f.nextSibling; n && !t && !hatFeld(n); n = n.nextSibling) { t = text(n); }
		}
		if (!kurz(t)) { t = kurz(d.text) || nachbar(f); }
		if (!t && f.form) {
			g = f.form.querySelector('button[type=submit],input[type=submit]');
			t = g ? (g.value && g.tagName === 'INPUT' ? g.value : g.textContent) : '';
		}
		t = kurz(String(t || f.placeholder || '').replace(/\s+/g, ' '));
		if (t) { f.setAttribute('aria-label', t); }
	}

	function alle() {
		var l = document.querySelectorAll(FELD), i;
		for (i = 0; i < l.length; i++) {
			try { benennen(l[i]); } catch (e) { /* eine fehlende Beschriftung darf die Seite nicht anhalten */ }
		}
	}

	alle();
	document.addEventListener('focusin', function (e) {
		if (e.target && e.target.matches && e.target.matches(FELD)) { try { benennen(e.target); } catch (x) { return; } }
	});
}());
