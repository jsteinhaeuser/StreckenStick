/* StreckenStick – Oberfläche. Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz */
'use strict';

const MONATE = ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
const $ = id => document.getElementById(id);
const D = { einstellungen: {}, fahrzeuge: [], kategorien: [], favoriten: [], orte: [], fahrten: [], sicherungen: [] };
let status = {};
let modus = 'direkt';
let bearbeiteId = null;
let neueFahrtId = null;
const ortWahl = { start: null, ziel: null };
let kmAuto = false;

/* ------------------------------------------------------------ Hilfen */

function esc(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
function zahl(s) { const t = String(s ?? '').trim().replace(/\s/g, ''); if (t === '') return null; const n = Number(t.includes(',') ? t.replace(/\./g, '').replace(',', '.') : t); return isNaN(n) ? NaN : n; }
function kmText(n) { return Number(n).toLocaleString('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 }); }
function euroText(n) { return Number(n).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' }); }
function zahlFeld(n) { return n == null ? '' : String(n).replace('.', ','); }
function datumDe(iso) { const [j, m, t] = iso.split('-'); return `${t}.${m}.${j}`; }
function iso(d) { const x = new Date(d); x.setMinutes(x.getMinutes() - x.getTimezoneOffset()); return x.toISOString().slice(0, 10); }
function heute() { return iso(new Date()); }
function neueId() { return Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join(''); }
let meldungTimer;
function melden(text, dauer = 3500) {
  const m = $('meldung'); m.textContent = text; m.classList.remove('versteckt');
  clearTimeout(meldungTimer); meldungTimer = setTimeout(() => m.classList.add('versteckt'), dauer);
}

async function api(aktion, daten, roh = false) {
  const opt = { credentials: 'same-origin', headers: { 'X-Fahrtenbuch': '1' } };
  if (daten instanceof FormData) { opt.method = 'POST'; opt.body = daten; }
  else if (daten !== undefined) { opt.method = 'POST'; opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(daten); }
  let r;
  try { r = await fetch('api.php?a=' + aktion, opt); }
  catch { const e = new Error('Der StreckenStick läuft nicht mehr. Bitte über das Startprogramm auf dem Stick neu starten.'); e.status = 0; throw e; }
  if (roh && r.ok) return r;
  let json = {};
  try { json = await r.json(); } catch {}
  if (!r.ok) {
    const e = new Error(json.fehler || 'Fehler ' + r.status); e.status = r.status;
    if (r.status === 401 && !['login', 'wiederherstellen', 'passwort_aendern', 'code_neu'].includes(aktion)) zeige('anmeldung');
    throw e;
  }
  if (json.daten) Object.assign(D, json.daten);
  return json;
}

function fahrzeugName(id) { const f = D.fahrzeuge.find(x => x.id === id); return f ? f.bezeichnung + (f.kennzeichen ? ' (' + f.kennzeichen + ')' : '') : '?'; }
function kategorieName(id) { return D.kategorien.find(x => x.id === id)?.name || ''; }

/* ------------------------------------------------------------ Ansichten */

const ANSICHTEN = ['einrichtung', 'code', 'anmeldung', 'beendet'];
const TABS = ['fahrt', 'uebersicht', 'einstellungen'];
let aktuellerTab = 'fahrt';

function zeige(ansicht) {
  for (const a of ANSICHTEN) $('v-' + a).classList.toggle('versteckt', a !== ansicht);
  for (const t of TABS) $('t-' + t).classList.add('versteckt');
  $('navigation').classList.add('versteckt');
  if (ansicht === 'anmeldung') { $('vergessen').classList.add('versteckt'); $('a-pw').value = ''; setTimeout(() => $('a-pw').focus(), 50); }
  if (ansicht === 'beendet') $('beenden').classList.add('versteckt');
}

function zeigeTab(tab) {
  aktuellerTab = tab;
  for (const a of ANSICHTEN) $('v-' + a).classList.add('versteckt');
  $('navigation').classList.remove('versteckt');
  for (const t of TABS) $('t-' + t).classList.toggle('versteckt', t !== tab);
  document.querySelectorAll('nav button').forEach(b => b.classList.toggle('aktiv', b.dataset.tab === tab));
  zeichnen();
}
document.querySelectorAll('nav button').forEach(b => b.onclick = () => zeigeTab(b.dataset.tab));

function zeichnen() {
  if (aktuellerTab === 'fahrt') zeichneFahrt();
  if (aktuellerTab === 'uebersicht') zeichneUebersicht();
  if (aktuellerTab === 'einstellungen') zeichneEinstellungen();
}

/* ------------------------------------------------------------ Ersteinrichtung */

let schritt = 1;
function zeigeSchritt(n) {
  schritt = n;
  document.querySelectorAll('[data-schritt]').forEach(d => d.classList.toggle('versteckt', Number(d.dataset.schritt) !== n));
  document.querySelectorAll('.schritte span').forEach(s => s.classList.toggle('an', Number(s.dataset.s) <= n));
  $('e-zurueck').classList.toggle('versteckt', n === 1);
  $('e-weiter').textContent = n === 3 ? 'StreckenStick einrichten' : 'Weiter';
  $('e-fehler').textContent = '';
  const erstes = document.querySelector(`[data-schritt="${n}"] input`); if (erstes) setTimeout(() => erstes.focus(), 30);
}
$('e-zurueck').onclick = () => zeigeSchritt(schritt - 1);
$('einrichtungForm').addEventListener('submit', async ev => {
  ev.preventDefault();
  const f = $('e-fehler');
  if (schritt === 1) {
    if (!$('e-name').value.trim()) { f.textContent = 'Bitte deinen Namen angeben.'; return; }
    const m = $('e-email').value.trim(); if (m && !$('e-email').checkValidity()) { f.textContent = 'Die E-Mail-Adresse sieht nicht gültig aus.'; return; }
    return zeigeSchritt(2);
  }
  if (schritt === 2) {
    if (!$('e-fz').value.trim()) { f.textContent = 'Bitte eine Bezeichnung angeben, z. B. „VW Golf“.'; return; }
    if ($('e-tacho').value.trim() && isNaN(zahl($('e-tacho').value))) { f.textContent = 'Der Tachostand ist keine gültige Zahl.'; return; }
    return zeigeSchritt(3);
  }
  if ($('e-pw').value.length < 6) { f.textContent = 'Das Passwort muss mindestens 6 Zeichen haben.'; return; }
  if ($('e-pw').value !== $('e-pw2').value) { f.textContent = 'Die beiden Passwörter stimmen nicht überein.'; return; }
  try {
    const r = await api('einrichten', {
      person: { name: $('e-name').value, strasse: $('e-strasse').value, plz: $('e-plz').value, ort: $('e-ort').value, telefon: $('e-telefon').value, email: $('e-email').value },
      fahrzeug: { bezeichnung: $('e-fz').value, kennzeichen: $('e-kz').value, tacho_beginn: $('e-tacho').value },
      passwort: $('e-pw').value,
    });
    await api('daten');
    zeigeCode(r.wiederherstellungscode);
  } catch (e) { f.textContent = e.message; }
});

/* ------------------------------------------------------------ Wiederherstellungs-Code */

function zeigeCode(code) {
  zeige('code');
  $('code-anzeige').textContent = code;
  $('code-name').textContent = D.einstellungen.name || '';
  $('code-datum').textContent = datumDe(heute());
  $('code-ok').checked = false; $('code-weiter').disabled = true;
}
$('code-ok').onchange = () => { $('code-weiter').disabled = !$('code-ok').checked; };
$('code-drucken').onclick = () => window.print();
$('code-weiter').onclick = () => { formularLeeren(); zeigeTab('fahrt'); };

/* ------------------------------------------------------------ Anmeldung, Passwort vergessen */

$('anmeldeForm').addEventListener('submit', async ev => {
  ev.preventDefault(); $('a-fehler').textContent = '';
  try { await api('login', { passwort: $('a-pw').value }); await api('daten'); formularLeeren(); zeigeTab('fahrt'); }
  catch (e) { $('a-fehler').textContent = e.message; }
});
let vergessenArt = 'code';
$('a-vergessen').onclick = ev => {
  ev.preventDefault();
  $('vergessen').classList.remove('versteckt');
  $('v-art-mail').classList.toggle('versteckt', !status.mailEingerichtet);
  setzeVergessenArt('code');
};
function setzeVergessenArt(art) {
  vergessenArt = art;
  document.querySelectorAll('#v-art button').forEach(b => b.classList.toggle('aktiv', b.dataset.art === art));
  $('v-mailbox').classList.toggle('versteckt', art !== 'mail');
  $('v-code-label').textContent = art === 'mail' ? 'Code aus der E-Mail' : 'Wiederherstellungs-Code';
  $('v-code').placeholder = art === 'mail' ? '6 Ziffern' : 'XXXX-XXXX-XXXX';
  $('v-fehler').textContent = '';
}
document.querySelectorAll('#v-art button').forEach(b => b.onclick = () => setzeVergessenArt(b.dataset.art));
$('v-senden').onclick = async () => {
  $('v-senden').disabled = true; $('v-gesendet').textContent = 'Wird gesendet …';
  try { const r = await api('mailcode', {}); $('v-gesendet').textContent = 'Code gesendet an ' + r.an + '. Bitte auch im Spam-Ordner nachsehen.'; }
  catch (e) { $('v-gesendet').textContent = ''; $('v-fehler').textContent = e.message; }
  finally { $('v-senden').disabled = false; }
};
$('vergessenForm').addEventListener('submit', async ev => {
  ev.preventDefault(); $('v-fehler').textContent = '';
  if ($('v-pw').value !== $('v-pw2').value) { $('v-fehler').textContent = 'Die beiden Passwörter stimmen nicht überein.'; return; }
  try {
    const r = await api('wiederherstellen', { art: vergessenArt, code: $('v-code').value, passwort: $('v-pw').value });
    await api('daten');
    $('v-code').value = $('v-pw').value = $('v-pw2').value = '';
    zeigeCode(r.wiederherstellungscode);
  } catch (e) { $('v-fehler').textContent = e.message; }
});

/* ------------------------------------------------------------ Fahrt erfassen */

function optionen(liste, wert, leerText) {
  return (leerText !== undefined ? `<option value="">${esc(leerText)}</option>` : '') +
    liste.map(x => `<option value="${x.id}"${x.id === wert ? ' selected' : ''}>${esc(x.text)}</option>`).join('');
}
function fahrzeugOptionen(wert, auchInaktive) {
  return optionen(D.fahrzeuge.filter(f => f.aktiv || auchInaktive || f.id === wert).map(f => ({ id: f.id, text: f.bezeichnung + (f.kennzeichen ? ' · ' + f.kennzeichen : '') + (f.aktiv ? '' : ' (nicht in Gebrauch)') })), wert);
}
function kategorieOptionen(wert, leer = '– keine –') { return optionen(D.kategorien.map(k => ({ id: k.id, text: k.name })), wert, leer); }

function zeichneFahrt() {
  const fz = Number($('f-fahrzeug').value) || D.fahrzeuge.find(f => f.aktiv)?.id;
  $('f-fahrzeug').innerHTML = fahrzeugOptionen(fz);
  const kat = Number($('f-kategorie').value) || Number(localStorage.getItem('fb_kategorie')) || D.kategorien[0]?.id;
  $('f-kategorie').innerHTML = kategorieOptionen(kat);
  $('favoritenChips').innerHTML = D.favoriten.length
    ? D.favoriten.map(f => `<button type="button" class="chip" data-fav="${f.id}">★ ${esc(f.name)}</button>`).join('') : '';
  const zaehle = werte => [...werte.reduce((m, w) => m.set(w, (m.get(w) || 0) + 1), new Map())].sort((a, b) => b[1] - a[1]).map(e => `<option value="${esc(e[0])}">`).join('');
  $('zwecke').innerHTML = zaehle(D.fahrten.map(f => f.zweck));
  const letzte = D.fahrten.slice(0, 12);
  $('letzteFahrten').innerHTML = letzte.length ? letzte.map(fahrtHtml).join('') : '<p class="hinweis">Noch keine Fahrten erfasst.</p>';
  ortGeaendert();
}

function fahrtHtml(f) {
  return `<div class="fahrt">
    <div class="fahrt-oben"><div>
      <div class="meta">${datumDe(f.datum)} · ${esc(f.fahrzeug)}${f.kategorie ? ' · ' + esc(f.kategorie) : ''}</div>
      <div class="route">${esc(f.start)} → ${esc(f.ziel)}</div>
      <div class="meta">${esc(f.zweck)}${f.km_start != null ? ` · Tacho ${kmText(f.km_start)} – ${kmText(f.km_ende)}` : ''}</div>
      ${f.notiz ? `<div class="notiz">${esc(f.notiz)}</div>` : ''}
    </div><div class="km">${kmText(f.km)} km</div></div>
    <div class="aktionen">
      <button type="button" class="klein" data-aktion="aendern" data-id="${esc(f.id)}">Ändern</button>
      <button type="button" class="klein" data-aktion="rueckfahrt" data-id="${esc(f.id)}">Rückfahrt</button>
      <button type="button" class="klein" data-aktion="favorit" data-id="${esc(f.id)}">★ Favorit</button>
      <button type="button" class="klein gefahr" data-aktion="loeschen" data-id="${esc(f.id)}">Löschen</button>
    </div></div>`;
}

function setzeModus(m) {
  modus = m;
  $('modusDirekt').classList.toggle('aktiv', m === 'direkt');
  $('modusTacho').classList.toggle('aktiv', m === 'tacho');
  $('boxDirekt').classList.toggle('versteckt', m !== 'direkt');
  $('boxTacho').classList.toggle('versteckt', m !== 'tacho');
  if (m === 'tacho' && !$('f-kmstart').value && !bearbeiteId) tachoVorschlag();
  kmHinweis(); ortGeaendert();
}
function tachoVorschlag() {
  const fz = D.fahrzeuge.find(f => f.id === Number($('f-fahrzeug').value));
  if (fz && fz.letzter_tacho != null) $('f-kmstart').value = zahlFeld(fz.letzter_tacho);
}
function kmHinweis() {
  const s = zahl($('f-kmstart').value), e = zahl($('f-kmende').value);
  $('kmHinweis').textContent = (modus === 'tacho' && s != null && e != null && e > s) ? `Gefahren: ${kmText(Math.round((e - s) * 10) / 10)} km` : '';
}
$('modusDirekt').onclick = () => setzeModus('direkt');
$('modusTacho').onclick = () => setzeModus('tacho');
$('f-kmstart').oninput = kmHinweis;
$('f-kmende').oninput = kmHinweis;
$('f-km').addEventListener('input', () => { kmAuto = false; $('routeHinweis').classList.add('versteckt'); });
$('f-fahrzeug').onchange = () => { if (modus === 'tacho' && !bearbeiteId) { $('f-kmstart').value = ''; tachoVorschlag(); kmHinweis(); } };
$('f-kategorie').onchange = () => localStorage.setItem('fb_kategorie', $('f-kategorie').value);

function formularLeeren() {
  bearbeiteId = null; neueFahrtId = null;
  const fz = $('f-fahrzeug').value, kat = $('f-kategorie').value;
  $('fahrtForm').reset();
  $('f-datum').value = heute();
  zeichneFahrt();
  if (fz) $('f-fahrzeug').value = fz;
  if (kat) $('f-kategorie').value = kat;
  $('formTitel').textContent = 'Neue Fahrt';
  $('speichern').textContent = 'Fahrt speichern';
  $('abbrechen').classList.add('versteckt');
  ortWahl.start = ortWahl.ziel = null; kmAuto = false;
  $('routeHinweis').classList.add('versteckt');
  setzeModus(modus);
}
$('abbrechen').onclick = formularLeeren;

function formularFuellen(f, art) {
  // art: 'aendern' | 'rueckfahrt' | 'favorit'
  bearbeiteId = art === 'aendern' ? f.id : null; neueFahrtId = null;
  $('f-datum').value = art === 'favorit' ? heute() : f.datum;
  if (f.fahrzeug_id) $('f-fahrzeug').innerHTML = fahrzeugOptionen(f.fahrzeug_id);
  if (f.kategorie_id) $('f-kategorie').value = f.kategorie_id;
  const tauschen = art === 'rueckfahrt';
  $('start').value = tauschen ? f.ziel : f.start;
  $('ziel').value = tauschen ? f.start : f.ziel;
  $('f-zweck').value = f.zweck || '';
  $('f-notiz').value = art === 'aendern' ? (f.notiz || '') : '';
  $('f-km').value = ''; $('f-kmstart').value = ''; $('f-kmende').value = '';
  if (art === 'aendern' && f.km_start != null) { $('f-kmstart').value = zahlFeld(f.km_start); $('f-kmende').value = zahlFeld(f.km_ende); setzeModus('tacho'); }
  else if (art === 'rueckfahrt' && f.km_ende != null) { $('f-kmstart').value = zahlFeld(f.km_ende); setzeModus('tacho'); }
  else if (modus === 'tacho' && art === 'favorit') { tachoVorschlag(); setzeModus('tacho'); if (f.km != null && zahl($('f-kmstart').value) != null) $('f-kmende').value = zahlFeld(Math.round((zahl($('f-kmstart').value) + f.km) * 10) / 10); kmHinweis(); }
  else { if (f.km != null) $('f-km').value = zahlFeld(f.km); setzeModus('direkt'); }
  $('formTitel').textContent = { aendern: 'Fahrt ändern', rueckfahrt: 'Rückfahrt', favorit: 'Neue Fahrt (Favorit)' }[art];
  $('speichern').textContent = art === 'aendern' ? 'Änderung speichern' : 'Fahrt speichern';
  $('abbrechen').classList.remove('versteckt');
  ortWahl.start = ortWahl.ziel = null; kmAuto = false;
  if (aktuellerTab !== 'fahrt') zeigeTab('fahrt');
  ortGeaendert();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

$('favoritenChips').addEventListener('click', ev => {
  const b = ev.target.closest('[data-fav]'); if (!b) return;
  const f = D.favoriten.find(x => x.id === Number(b.dataset.fav)); if (f) formularFuellen(f, 'favorit');
});

async function fahrtAktion(ev) {
  const b = ev.target.closest('button[data-aktion]'); if (!b) return;
  const f = D.fahrten.find(x => x.id === b.dataset.id); if (!f) return;
  const a = b.dataset.aktion;
  if (a === 'aendern' || a === 'rueckfahrt') return formularFuellen(f, a);
  if (a === 'favorit') {
    const name = prompt('Name für den Favoriten:', `${f.start} → ${f.ziel}`);
    if (name === null) return;
    try { await api('favorit_speichern', { name, start: f.start, ziel: f.ziel, km: f.km, zweck: f.zweck, kategorie_id: f.kategorie_id, fahrzeug_id: f.fahrzeug_id }); melden('Favorit gespeichert.'); zeichnen(); }
    catch (e) { melden(e.message); }
  }
  if (a === 'loeschen') {
    if (!confirm(`Fahrt vom ${datumDe(f.datum)} (${f.start} → ${f.ziel}) wirklich löschen?`)) return;
    try { await api('fahrt_loeschen', { id: f.id }); if (bearbeiteId === f.id) formularLeeren(); melden('Fahrt gelöscht.'); zeichnen(); }
    catch (e) { melden(e.message); }
  }
}
$('letzteFahrten').addEventListener('click', fahrtAktion);
$('u-liste').addEventListener('click', fahrtAktion);

function formularFahrt() {
  let km = null, kmStart = null, kmEnde = null;
  if (modus === 'direkt') {
    km = zahl($('f-km').value);
    if (km == null || isNaN(km) || !(km > 0) || km > 5000) throw new Error('Bitte gültige Kilometer eingeben.');
  } else {
    kmStart = zahl($('f-kmstart').value); kmEnde = zahl($('f-kmende').value);
    if (kmStart == null || kmEnde == null || isNaN(kmStart) || isNaN(kmEnde) || kmEnde <= kmStart) throw new Error('Tacho Ende muss größer als Tacho Start sein.');
    km = Math.round((kmEnde - kmStart) * 10) / 10;
  }
  if (!bearbeiteId && !neueFahrtId) neueFahrtId = neueId();
  return {
    id: bearbeiteId || neueFahrtId, datum: $('f-datum').value, fahrzeug_id: Number($('f-fahrzeug').value),
    kategorie_id: Number($('f-kategorie').value) || null, start: $('start').value.trim(), ziel: $('ziel').value.trim(),
    km_start: kmStart, km_ende: kmEnde, km, zweck: $('f-zweck').value.trim(), notiz: $('f-notiz').value.trim(),
  };
}

$('fahrtForm').addEventListener('submit', async ev => {
  ev.preventDefault();
  let fahrt;
  try { fahrt = formularFahrt(); } catch (e) { melden(e.message); return; }
  const orte = ['start', 'ziel'].filter(k => ortWahl[k]).map(k => ({ name: fahrt[k], lat: ortWahl[k].lat, lon: ortWahl[k].lon }));
  try {
    let r = await api('fahrt_speichern', { fahrt, orte });
    if (r.luecke) {
      if (!confirm(r.luecke + '\n\nTrotzdem speichern?')) return;
      r = await api('fahrt_speichern', { fahrt, orte, bestaetigt: true });
    }
    const warAenderung = !!bearbeiteId;
    melden(warAenderung ? 'Änderung gespeichert.' : `Fahrt gespeichert (${kmText(fahrt.km)} km).`);
    formularLeeren();
  } catch (e) { melden(e.message); }
});

$('alsFavorit').onclick = async () => {
  const start = $('start').value.trim(), ziel = $('ziel').value.trim();
  if (!start || !ziel) { melden('Für einen Favoriten bitte Start und Ziel ausfüllen.'); return; }
  const name = prompt('Name für den Favoriten:', `${start} → ${ziel}`);
  if (name === null) return;
  let km = null;
  if (modus === 'direkt') km = zahl($('f-km').value);
  else { const s = zahl($('f-kmstart').value), e = zahl($('f-kmende').value); if (s != null && e != null && e > s) km = Math.round((e - s) * 10) / 10; }
  try {
    await api('favorit_speichern', { name, start, ziel, km: isNaN(km) ? null : km, zweck: $('f-zweck').value, kategorie_id: Number($('f-kategorie').value) || null, fahrzeug_id: Number($('f-fahrzeug').value) });
    melden('Favorit gespeichert.'); zeichneFahrt();
  } catch (e) { melden(e.message); }
};

/* ------------------------------------------------------------ Orte, Adresssuche, Route */

function koord(feld) {
  if (ortWahl[feld]) return ortWahl[feld];
  const n = $(feld).value.trim();
  return D.orte.find(o => o.name === n) || null;
}
function ortInfo(feld) {
  const el = $('info-' + feld);
  if (ortWahl[feld]) { el.textContent = '📍 Adresse gewählt – darf umbenannt werden, z. B. in „Zuhause“.'; el.className = 'hinweis ok'; }
  else if (koord(feld)) { el.textContent = '📍 Ort bekannt'; el.className = 'hinweis ok'; }
  else { el.textContent = $(feld).value.trim().length >= 3 ? 'Für automatische km: 🔍 und Adresse wählen.' : ''; el.className = 'hinweis'; }
}
let routeNr = 0;
const routeCache = new Map();
async function ortGeaendert() {
  ortInfo('start'); ortInfo('ziel');
  $('karteOeffnen').disabled = !($('start').value.trim() && $('ziel').value.trim());
  const h = $('routeHinweis'), a = koord('start'), b = koord('ziel');
  if (!a || !b || (a.lat === b.lat && a.lon === b.lon)) { h.classList.add('versteckt'); return; }
  const schl = [a.lat, a.lon, b.lat, b.lon].map(n => n.toFixed(5)).join(',');
  const nr = ++routeNr;
  let km = routeCache.get(schl);
  if (km === undefined) {
    h.textContent = 'Strecke wird berechnet …'; h.classList.remove('versteckt');
    try { km = (await api(`strecke&von=${a.lat},${a.lon}&nach=${b.lat},${b.lon}`)).km; routeCache.set(schl, km); }
    catch { if (nr === routeNr) h.textContent = 'Strecke konnte nicht berechnet werden (Internet?).'; return; }
  }
  if (nr !== routeNr) return;
  if (modus === 'direkt' && (kmAuto || !$('f-km').value.trim())) { $('f-km').value = zahlFeld(km); kmAuto = true; }
  h.textContent = `Route laut Karte: ${kmText(km)} km` + (modus === 'direkt' ? ' (eingetragen – bei Umwegen bitte anpassen)' : '');
  h.classList.remove('versteckt');
}
function bekannteOrte(text) {
  const t = text.trim().toLowerCase(), n = new Map();
  for (const f of D.fahrten) for (const x of [f.start, f.ziel]) n.set(x, (n.get(x) || 0) + 1);
  for (const o of D.orte) if (!n.has(o.name)) n.set(o.name, 0);
  return [...n].filter(([x]) => !t || x.toLowerCase().includes(t)).sort((a, b) => b[1] - a[1]).slice(0, 6)
    .map(([x]) => ({ name: x, bekannt: D.orte.some(o => o.name === x) }));
}
function zeigeVorschlaege(feld, adressen, info) {
  const box = $('vorschlaege-' + feld);
  const eigene = bekannteOrte($(feld).value).filter(o => o.name !== $(feld).value.trim() || adressen);
  let html = '';
  if (eigene.length) html += '<div class="gruppe">Bisherige Orte</div>' + eigene.map(o => `<button type="button" data-name="${esc(o.name)}">${o.bekannt ? '📍 ' : ''}${esc(o.name)}</button>`).join('');
  if (info) html += `<div class="info">${esc(info)}</div>`;
  if (adressen && adressen.length) html += '<div class="gruppe">Adressen</div>' + adressen.map((a, i) => `<button type="button" data-adresse="${i}">${esc(a.name)}</button>`).join('') + '<div class="quelle">Daten © OpenStreetMap-Mitwirkende</div>';
  box._adressen = adressen || [];
  box.innerHTML = html;
  box.classList.toggle('versteckt', html === '');
}
async function adresseSuchen(feld) {
  const t = $(feld).value.trim();
  if (t.length < 3) { melden('Bitte Straße, Hausnummer und Ort eingeben.'); $(feld).focus(); return; }
  zeigeVorschlaege(feld, null, 'Suche …');
  try { const r = await api('adresse&q=' + encodeURIComponent(t)); zeigeVorschlaege(feld, r.treffer, r.treffer.length ? '' : 'Keine Adresse gefunden. Tipp: Straße, Hausnummer und Ort eingeben.'); }
  catch (e) { zeigeVorschlaege(feld, null, e.message); }
}
for (const feld of ['start', 'ziel']) {
  const ein = $(feld), box = $('vorschlaege-' + feld);
  ein.addEventListener('input', () => {
    if (!ein.value.trim() || D.orte.some(o => o.name === ein.value.trim())) ortWahl[feld] = null;
    zeigeVorschlaege(feld, null, ''); ortGeaendert();
  });
  ein.addEventListener('focus', () => zeigeVorschlaege(feld, null, ''));
  ein.addEventListener('keydown', ev => { if (ev.key === 'Enter') { ev.preventDefault(); adresseSuchen(feld); } if (ev.key === 'Escape') box.classList.add('versteckt'); });
  box.addEventListener('pointerdown', ev => ev.preventDefault());
  box.addEventListener('click', ev => {
    const b = ev.target.closest('button'); if (!b) return;
    if (b.dataset.adresse !== undefined) { const a = box._adressen[Number(b.dataset.adresse)]; ein.value = a.name; ortWahl[feld] = { lat: a.lat, lon: a.lon }; }
    else { ein.value = b.dataset.name; ortWahl[feld] = null; }
    box.classList.add('versteckt'); ortGeaendert();
  });
}
document.querySelectorAll('button.suchen').forEach(b => b.onclick = () => adresseSuchen(b.dataset.feld));
function ausserhalb(ev) {
  const z = ev.target.closest && ev.target.closest('.ort-zeile');
  for (const f of ['start', 'ziel']) if (!z || !z.contains($(f))) $('vorschlaege-' + f).classList.add('versteckt');
}
document.addEventListener('pointerdown', ausserhalb);
document.addEventListener('focusin', ausserhalb);
$('tauschen').onclick = () => {
  const t = $('start').value; $('start').value = $('ziel').value; $('ziel').value = t;
  [ortWahl.start, ortWahl.ziel] = [ortWahl.ziel, ortWahl.start]; ortGeaendert();
};
$('karteOeffnen').onclick = () => {
  const p = f => { const k = koord(f); return k ? `${k.lat},${k.lon}` : $(f).value.trim(); };
  window.open('https://www.google.com/maps/dir/?api=1&travelmode=driving&origin=' + encodeURIComponent(p('start')) + '&destination=' + encodeURIComponent(p('ziel')), '_blank', 'noopener');
};

/* ------------------------------------------------------------ Übersicht & Export */

function zeitraum(art) {
  const d = new Date(), j = d.getFullYear(), m = d.getMonth(), q = Math.floor(m / 3);
  const r = (a, b) => [iso(a), iso(b)];
  switch (art) {
    case 'monat': return r(new Date(j, m, 1), new Date(j, m + 1, 0));
    case 'vormonat': return r(new Date(j, m - 1, 1), new Date(j, m, 0));
    case 'quartal': return r(new Date(j, q * 3, 1), new Date(j, q * 3 + 3, 0));
    case 'vorquartal': return r(new Date(j, q * 3 - 3, 1), new Date(j, q * 3, 0));
    case 'jahr': return r(new Date(j, 0, 1), new Date(j, 11, 31));
    case 'vorjahr': return r(new Date(j - 1, 0, 1), new Date(j - 1, 11, 31));
    default: return ['', ''];
  }
}
$('u-schnell').onchange = () => {
  if ($('u-schnell').value !== 'frei') { const [v, b] = zeitraum($('u-schnell').value); $('u-von').value = v; $('u-bis').value = b; }
  zeichneUebersicht();
};
['u-von', 'u-bis'].forEach(id => $(id).onchange = () => { $('u-schnell').value = 'frei'; zeichneUebersicht(); });
['u-fahrzeug', 'u-kategorie'].forEach(id => $(id).onchange = zeichneUebersicht);

function filter() {
  return { von: $('u-von').value, bis: $('u-bis').value, fahrzeug_id: Number($('u-fahrzeug').value) || '', kategorie_id: Number($('u-kategorie').value) || '' };
}
function gefiltert() {
  const f = filter();
  return D.fahrten.filter(x => (!f.von || x.datum >= f.von) && (!f.bis || x.datum <= f.bis)
    && (!f.fahrzeug_id || x.fahrzeug_id === f.fahrzeug_id) && (!f.kategorie_id || x.kategorie_id === f.kategorie_id));
}
function zeichneUebersicht() {
  const fz = Number($('u-fahrzeug').value) || '', kat = Number($('u-kategorie').value) || '';
  $('u-fahrzeug').innerHTML = optionen(D.fahrzeuge.map(f => ({ id: f.id, text: f.bezeichnung + (f.kennzeichen ? ' · ' + f.kennzeichen : '') })), fz, 'Alle Fahrzeuge');
  $('u-kategorie').innerHTML = kategorieOptionen(kat, 'Alle Kategorien');
  if (!$('u-von').value && !$('u-bis').value && $('u-schnell').value !== 'alles' && $('u-schnell').value !== 'frei') {
    const [v, b] = zeitraum($('u-schnell').value); $('u-von').value = v; $('u-bis').value = b;
  }
  const l = gefiltert();
  const km = l.reduce((s, f) => s + f.km, 0);
  const cent = D.einstellungen.pauschale_aktiv === '1' ? Number(D.einstellungen.pauschale_cent || 30) : 0;
  $('u-werte').innerHTML = `<div class="wert"><b>${l.length}</b><span>Fahrten</span></div>
    <div class="wert"><b>${kmText(km)} km</b><span>gefahren</span></div>` +
    (cent ? `<div class="wert"><b>${euroText(km * cent / 100)}</b><span>Pauschale ${euroText(cent / 100)}/km</span></div>` : '');
  const gruppe = (schl) => { const m = new Map(); for (const f of l) { const k = schl(f); const w = m.get(k) || { n: 0, km: 0 }; w.n++; w.km += f.km; m.set(k, w); } return m; };
  const tabelle = (titel, m, sortiert) => {
    const zeilen = [...m].sort(sortiert ? (a, b) => a[0].localeCompare(b[0]) : (a, b) => b[1].km - a[1].km);
    return `<tr><th>${titel}</th><th class="z">Fahrten</th><th class="z">km</th>${cent ? '<th class="z">Betrag</th>' : ''}</tr>` +
      (zeilen.length ? zeilen.map(([k, w]) => `<tr><td>${esc(sortiert ? MONATE[Number(k.slice(5, 7)) - 1] + ' ' + k.slice(0, 4) : k)}</td><td class="z">${w.n}</td><td class="z">${kmText(w.km)}</td>${cent ? `<td class="z">${euroText(w.km * cent / 100)}</td>` : ''}</tr>`).join('')
        : `<tr><td colspan="4" class="meta">Keine Fahrten</td></tr>`);
  };
  $('u-monate').innerHTML = tabelle('Monat', gruppe(f => f.datum.slice(0, 7)), true);
  $('u-kategorien').innerHTML = tabelle('Kategorie', gruppe(f => f.kategorie || 'ohne Kategorie'), false);
  $('u-anzahl').textContent = l.length + ' Fahrten';
  $('u-liste').innerHTML = l.length ? l.map(fahrtHtml).join('') : '<p class="hinweis">Keine Fahrten in dieser Auswahl.</p>';
}

function exportUrl(format) {
  const p = new URLSearchParams({ a: 'export', format, ...Object.fromEntries(Object.entries(filter()).filter(([, v]) => v !== '')) });
  return 'api.php?' + p.toString();
}
async function herunterladen(format) {
  try {
    const r = await api(exportUrl(format).replace('api.php?a=', ''), undefined, true);
    const blob = await r.blob();
    const name = (r.headers.get('Content-Disposition') || '').match(/filename="([^"]+)"/)?.[1] || 'Fahrtenbuch.' + format;
    const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name;
    document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 10000);
    return name;
  } catch (e) { melden(e.message); return null; }
}
document.querySelectorAll('[data-export]').forEach(b => b.onclick = () => herunterladen(b.dataset.export));
$('u-drucken').onclick = async () => {
  try {
    const r = await api(exportUrl('druck').replace('api.php?a=export', 'drucken'));
    $('druckseite').innerHTML = r.html;
    document.body.classList.add('drucken');
    window.print();
  } catch (e) { melden(e.message); }
};
window.addEventListener('afterprint', () => { document.body.classList.remove('drucken'); $('druckseite').innerHTML = ''; });

$('u-mail').onclick = () => {
  const ohne = !D.einstellungen.mail_eingerichtet;
  $('d-mail-ohne').classList.toggle('versteckt', !ohne);
  $('d-mail-senden').textContent = ohne ? 'Datei speichern und Mail-Programm öffnen' : 'Senden';
  $('d-mail-an').value = D.einstellungen.mail_empfaenger || '';
  const f = filter();
  const zr = f.von && f.bis ? `${datumDe(f.von)} – ${datumDe(f.bis)}` : 'alle Fahrten';
  $('d-mail-auswahl').textContent = `Auswahl: ${zr}, ${gefiltert().length} Fahrten`;
  $('d-mail-betreff').value = `Fahrtenbuch ${zr}`;
  $('d-mail-text').value = `Hallo,\n\nanbei mein Fahrtenbuch für ${zr}.\n\nViele Grüße\n${D.einstellungen.name || ''}`;
  $('d-mail-fehler').textContent = '';
  $('d-mail').showModal();
};
$('d-mail-form').addEventListener('submit', async ev => {
  ev.preventDefault();
  const an = $('d-mail-an').value.trim();
  if (!D.einstellungen.mail_eingerichtet) {
    const name = await herunterladen($('d-mail-format').value);
    if (!name) return;
    location.href = `mailto:${encodeURIComponent(an)}?subject=${encodeURIComponent($('d-mail-betreff').value)}&body=${encodeURIComponent($('d-mail-text').value + '\n\n(Anhang: ' + name + ')')}`;
    $('d-mail').close(); return;
  }
  $('d-mail-senden').disabled = true; $('d-mail-fehler').textContent = '';
  try {
    await api('export_mail', { an, betreff: $('d-mail-betreff').value, text: $('d-mail-text').value, format: $('d-mail-format').value, filter: filter() });
    D.einstellungen.mail_empfaenger = an; $('d-mail').close(); melden('E-Mail gesendet an ' + an + '.');
  } catch (e) { $('d-mail-fehler').textContent = e.message; }
  finally { $('d-mail-senden').disabled = false; }
});
document.querySelectorAll('[data-schliessen]').forEach(b => b.onclick = () => b.closest('dialog').close());

/* ------------------------------------------------------------ Einstellungen */

function zeichneEinstellungen() {
  const e = D.einstellungen;
  for (const el of $('s-person').elements) if (el.name) el.value = e[el.name] || '';
  $('s-p-aktiv').checked = e.pauschale_aktiv === '1';
  $('s-p-satz').value = (Number(e.pauschale_cent || 30) / 100).toFixed(2).replace('.', ',');
  for (const el of $('s-mail').elements) if (el.name) el.value = e[el.name] || (el.name === 'smtp_sicherheit' ? 'starttls' : '');
  $('s-smtp-passwort').value = '';
  $('s-pw-bereinigt').classList.add('versteckt');
  anbieterHinweis();
  $('s-smtp-passwort').placeholder = e.smtp_passwort_gesetzt ? '•••••• (gespeichert)' : '';
  $('s-mail-status').textContent = e.mail_eingerichtet ? '✓ E-Mail-Versand ist eingerichtet.' : (e.email ? 'Noch nicht eingerichtet.' : 'Bitte zuerst bei „Persönliche Daten“ deine E-Mail-Adresse eintragen.');
  $('s-mail-status').className = 'hinweis' + (e.mail_eingerichtet ? ' ok' : '');
  $('s-laender').value = e.karte_laender || '';
  $('fz-liste').innerHTML = D.fahrzeuge.map(f => `<div class="liste-zeile"><div class="text"><b>${esc(f.bezeichnung)}</b> ${f.kennzeichen ? '· ' + esc(f.kennzeichen) : ''}
    <div class="meta">${f.aktiv ? 'in Gebrauch' : 'nicht mehr in Gebrauch'}${f.letzter_tacho != null ? ' · Tacho zuletzt ' + kmText(f.letzter_tacho) + ' km' : ''}</div></div>
    <button type="button" class="klein" data-fz="${f.id}">Bearbeiten</button></div>`).join('');
  $('kat-liste').innerHTML = D.kategorien.map(k => `<div class="liste-zeile"><div class="text">${esc(k.name)} <span class="meta">(${k.anzahl} Fahrten)</span></div>
    <button type="button" class="klein" data-kat-umbenennen="${k.id}">Umbenennen</button>
    <button type="button" class="klein gefahr" data-kat-loeschen="${k.id}"${k.anzahl ? ' disabled title="Wird von Fahrten verwendet"' : ''}>Löschen</button></div>`).join('');
  $('fav-liste').innerHTML = D.favoriten.length ? D.favoriten.map(f => `<div class="liste-zeile"><div class="text">★ ${esc(f.name)}
    <div class="meta">${esc(f.start)} → ${esc(f.ziel)}${f.km != null ? ' · ' + kmText(f.km) + ' km' : ''}${f.zweck ? ' · ' + esc(f.zweck) : ''}</div></div>
    <button type="button" class="klein" data-fav-umbenennen="${f.id}">Umbenennen</button>
    <button type="button" class="klein gefahr" data-fav-loeschen="${f.id}">Löschen</button></div>`).join('') : '<p class="hinweis">Noch keine Favoriten.</p>';
  $('s-sicherungen').innerHTML = D.sicherungen.length ? '<table>' + D.sicherungen.slice(0, 5).map(s => `<tr><td>${esc(s.name)}</td><td class="z">${(s.groesse / 1024).toFixed(0)} KB</td></tr>`).join('') + '</table>' : '<p class="hinweis">Noch keine Sicherung.</p>';
  $('s-imp-fz').innerHTML = fahrzeugOptionen(Number($('s-imp-fz').value) || D.fahrzeuge[0]?.id, true);
  $('s-imp-kat').innerHTML = kategorieOptionen(Number($('s-imp-kat').value) || D.kategorien[0]?.id);
  $('ueber-version').textContent = status.version; $('ueber-autor').textContent = status.autor;
}

async function speichernEinstellungen(daten, text = 'Gespeichert.') {
  try { await api('einstellungen_speichern', daten); melden(text); zeichnen(); return true; } catch (e) { melden(e.message); return false; }
}
$('s-person').addEventListener('submit', ev => { ev.preventDefault(); const d = {}; for (const el of ev.target.elements) if (el.name) d[el.name] = el.value; speichernEinstellungen(d); });
$('s-pauschale').addEventListener('submit', ev => {
  ev.preventDefault();
  const satz = zahl($('s-p-satz').value);
  if (satz == null || isNaN(satz) || satz < 0 || satz > 5) { melden('Bitte einen Satz zwischen 0 und 5 € eingeben, z. B. 0,30.'); return; }
  speichernEinstellungen({ pauschale_aktiv: $('s-p-aktiv').checked ? '1' : '0', pauschale_cent: String(Math.round(satz * 100)) });
});
$('s-karte').addEventListener('submit', ev => { ev.preventDefault(); speichernEinstellungen({ karte_laender: $('s-laender').value.replace(/\s/g, '').toLowerCase() }); });
// Hinweise je Anbieter: wo es das (App-)Passwort gibt. Schluessel ist der SMTP-Server.
const link = (url, text) => `<a href="${url}" target="_blank" rel="noopener">${text}</a>`;
const ANBIETER_HINWEISE = {
  'smtp.gmail.com': `<p><b>Gmail verlangt ein App-Passwort</b>, dein normales Google-Passwort funktioniert hier nicht.</p>
    <p>${link('https://myaccount.google.com/apppasswords', 'App-Passwort bei Google erstellen')}, als Name z. B. „StreckenStick“.
    Dafür muss in deinem Google-Konto die <b>Bestätigung in zwei Schritten</b> eingeschaltet sein.
    Das angezeigte Passwort einfach kopieren und unten einfügen, die Leerzeichen entfernt der StreckenStick selbst.</p>`,
  'smtp.mail.me.com': `<p><b>iCloud verlangt ein app-spezifisches Passwort.</b> Du erstellst es unter
    ${link('https://account.apple.com', 'account.apple.com')} → Anmelden und Sicherheit → App-spezifische Passwörter.</p>
    <p>Als Benutzername deine iCloud-Adresse eintragen (…@icloud.com).</p>`,
  'mail.gmx.net': `<p>Im GMX-Postfach unter <b>Einstellungen → POP3/IMAP Abruf</b> den Zugriff über externe Programme erlauben.
    Ist die Zwei-Faktor-Authentifizierung eingeschaltet, brauchst du ein anwendungsspezifisches Passwort aus den Sicherheitseinstellungen.</p>`,
  'smtp.web.de': `<p>Im WEB.DE-Postfach unter <b>Einstellungen → POP3/IMAP Abruf</b> den Zugriff über externe Programme erlauben.
    Ist die Zwei-Faktor-Authentifizierung eingeschaltet, brauchst du ein anwendungsspezifisches Passwort aus den Sicherheitseinstellungen.</p>`,
  'securesmtp.t-online.de': `<p>Hier gilt <b>nicht</b> das Passwort für das Kundencenter, sondern ein eigenes <b>E-Mail-Passwort</b>.
    Du legst es im Telekom Kundencenter bei den E-Mail-Einstellungen unter „Passwörter“ an.</p>`,
};
const NORMALES_PASSWORT = '<p>Hier reicht normalerweise das Passwort deines Postfachs. Ist eine Zwei-Faktor-Anmeldung eingeschaltet, brauchst du ein App-Passwort aus den Sicherheitseinstellungen des Postfachs.</p>';
function anbieterHinweis() {
  const server = $('s-smtp-server').value.trim().toLowerCase();
  const passend = [...$('s-anbieter').options].find(o => o.value.split('|')[0] === server);
  $('s-anbieter').value = passend ? passend.value : (server ? 'anderer' : '');
  const html = ANBIETER_HINWEISE[server] || (passend ? NORMALES_PASSWORT : '');
  $('s-anbieter-hinweis').innerHTML = html;
  $('s-anbieter-hinweis').classList.toggle('versteckt', html === '');
}
$('s-anbieter').onchange = () => {
  const v = $('s-anbieter').value;
  if (v && v !== 'anderer') {
    const [server, port, sich] = v.split('|');
    $('s-smtp-server').value = server; $('s-smtp-port').value = port; $('s-smtp-sicherheit').value = sich;
    if (!$('s-smtp-benutzer').value) $('s-smtp-benutzer').value = D.einstellungen.email || '';
    anbieterHinweis();
  } else {
    $('s-anbieter-hinweis').classList.add('versteckt');
  }
};
$('s-smtp-server').addEventListener('input', anbieterHinweis);
// App-Passwoerter in Vierergruppen ("abcd efgh ijkl mnop") ohne Leerzeichen uebernehmen
$('s-smtp-passwort').addEventListener('input', () => {
  const p = $('s-smtp-passwort'), t = p.value.trim();
  const gruppen = /^[A-Za-z0-9]{4}([\s\u00A0]+[A-Za-z0-9]{4}){3}$/.test(t);
  if (gruppen) p.value = t.replace(/[\s\u00A0]+/g, '');
  $('s-pw-bereinigt').classList.toggle('versteckt', !gruppen);
});
$('s-mail').addEventListener('submit', ev => {
  ev.preventDefault();
  const d = {}; for (const el of ev.target.elements) if (el.name) d[el.name] = el.value.trim();
  if ($('s-smtp-passwort').value) d.smtp_passwort = $('s-smtp-passwort').value;
  speichernEinstellungen(d, 'E-Mail-Einstellungen gespeichert. Jetzt am besten eine Test-Mail senden.');
});
$('s-mail-test').onclick = async () => {
  $('s-mail-test').disabled = true; $('s-mail-status').textContent = 'Test-Mail wird gesendet …';
  try { await api('mail_test', {}); $('s-mail-status').textContent = '✓ Test-Mail gesendet an ' + D.einstellungen.email + '.'; $('s-mail-status').className = 'hinweis ok'; }
  catch (e) { $('s-mail-status').textContent = e.message; $('s-mail-status').className = 'hinweis warn'; }
  finally { $('s-mail-test').disabled = false; }
};
$('s-mail-loeschen').onclick = () => {
  if (!confirm('Mail-Zugang (Server, Benutzer, Passwort) vom Stick entfernen?')) return;
  speichernEinstellungen({ smtp_server: '', smtp_port: '', smtp_benutzer: '', smtp_absender: '', smtp_passwort_loeschen: true }, 'Mail-Zugang entfernt.');
};
$('s-passwort').addEventListener('submit', async ev => {
  ev.preventDefault();
  if ($('s-pw-neu').value !== $('s-pw-neu2').value) { melden('Die beiden neuen Passwörter stimmen nicht überein.'); return; }
  try {
    const r = await api('passwort_aendern', { alt: $('s-pw-alt').value, neu: $('s-pw-neu').value });
    ev.target.reset(); melden('Passwort geändert. Bitte den neuen Wiederherstellungs-Code notieren.'); zeigeCode(r.wiederherstellungscode);
  } catch (e) { melden(e.message); }
});
$('s-code-neu').onclick = async () => {
  const pw = $('s-pw-alt').value || prompt('Zur Sicherheit bitte dein Passwort eingeben:');
  if (!pw) return;
  try { const r = await api('code_neu', { passwort: pw }); $('s-pw-alt').value = ''; zeigeCode(r.wiederherstellungscode); }
  catch (e) { melden(e.message); }
};
$('s-sichern').onclick = async () => { try { const r = await api('sicherung', {}); melden('Gesichert: ' + r.name); zeichnen(); } catch (e) { melden(e.message); } };
$('s-import').addEventListener('submit', async ev => {
  ev.preventDefault();
  const datei = $('s-imp-datei').files[0];
  if (!datei) { melden('Bitte eine CSV-Datei auswählen.'); return; }
  const fd = new FormData(); fd.append('datei', datei); fd.append('fahrzeug_id', $('s-imp-fz').value); fd.append('kategorie_id', $('s-imp-kat').value);
  $('s-imp-ergebnis').textContent = 'Wird importiert …';
  try {
    const r = await api('import', fd), e = r.ergebnis;
    $('s-imp-ergebnis').textContent = `${e.importiert} Fahrten übernommen, ${e.uebersprungen} übersprungen (doppelt oder keine Fahrt).` + (e.fehler.length ? ' Probleme: ' + e.fehler.join(' · ') : '');
    $('s-imp-ergebnis').className = 'hinweis ' + (e.fehler.length ? 'warn' : 'ok');
    $('s-import').reset(); zeichnen();
  } catch (err) { $('s-imp-ergebnis').textContent = err.message; $('s-imp-ergebnis').className = 'hinweis warn'; }
});

// Fahrzeug-Dialog
function fahrzeugDialog(f) {
  $('d-fz-titel').textContent = f ? 'Fahrzeug bearbeiten' : 'Neues Fahrzeug';
  $('d-fz-id').value = f?.id || ''; $('d-fz-bez').value = f?.bezeichnung || ''; $('d-fz-kz').value = f?.kennzeichen || '';
  $('d-fz-tacho').value = zahlFeld(f?.tacho_beginn); $('d-fz-aktiv').checked = f ? f.aktiv : true;
  $('d-fz-loeschen').classList.toggle('versteckt', !f); $('d-fz-fehler').textContent = '';
  $('d-fahrzeug').showModal();
}
$('fz-neu').onclick = () => fahrzeugDialog(null);
$('fz-liste').addEventListener('click', ev => { const b = ev.target.closest('[data-fz]'); if (b) fahrzeugDialog(D.fahrzeuge.find(f => f.id === Number(b.dataset.fz))); });
$('d-fz-form').addEventListener('submit', async ev => {
  ev.preventDefault();
  try {
    await api('fahrzeug_speichern', { id: Number($('d-fz-id').value) || 0, bezeichnung: $('d-fz-bez').value, kennzeichen: $('d-fz-kz').value, tacho_beginn: $('d-fz-tacho').value, aktiv: $('d-fz-aktiv').checked });
    $('d-fahrzeug').close(); melden('Fahrzeug gespeichert.'); zeichnen();
  } catch (e) { $('d-fz-fehler').textContent = e.message; }
});
$('d-fz-loeschen').onclick = async () => {
  if (!confirm('Fahrzeug wirklich löschen?')) return;
  try { await api('fahrzeug_loeschen', { id: Number($('d-fz-id').value) }); $('d-fahrzeug').close(); melden('Fahrzeug gelöscht.'); zeichnen(); }
  catch (e) { $('d-fz-fehler').textContent = e.message; }
};
// Kategorien und Favoriten
$('kat-neu').onclick = async () => { const n = prompt('Name der neuen Kategorie:'); if (!n) return; try { await api('kategorie_speichern', { name: n }); zeichnen(); } catch (e) { melden(e.message); } };
$('kat-liste').addEventListener('click', async ev => {
  const u = ev.target.closest('[data-kat-umbenennen]'), l = ev.target.closest('[data-kat-loeschen]');
  try {
    if (u) { const k = D.kategorien.find(x => x.id === Number(u.dataset.katUmbenennen)); const n = prompt('Neuer Name:', k.name); if (n) await api('kategorie_speichern', { id: k.id, name: n }); }
    if (l && confirm('Kategorie löschen?')) await api('kategorie_loeschen', { id: Number(l.dataset.katLoeschen) });
    zeichnen();
  } catch (e) { melden(e.message); }
});
$('fav-liste').addEventListener('click', async ev => {
  const u = ev.target.closest('[data-fav-umbenennen]'), l = ev.target.closest('[data-fav-loeschen]');
  try {
    if (u) { const f = D.favoriten.find(x => x.id === Number(u.dataset.favUmbenennen)); const n = prompt('Neuer Name:', f.name); if (n) await api('favorit_speichern', { ...f, name: n }); }
    if (l && confirm('Favorit löschen?')) await api('favorit_loeschen', { id: Number(l.dataset.favLoeschen) });
    zeichnen();
  } catch (e) { melden(e.message); }
});

/* ------------------------------------------------------------ Beenden, Lebenszeichen */

$('beenden').onclick = async () => {
  if (!confirm('StreckenStick beenden? Danach kannst du den Stick auswerfen und abziehen.')) return;
  try { await api('beenden', {}); } catch {}
  zeige('beendet');
};
setInterval(() => { if (!$('v-beendet').classList.contains('versteckt')) return; fetch('api.php?a=ping').catch(() => {}); }, 30000);

/* ------------------------------------------------------------ Start */

(async function start() {
  try { status = await api('status'); } catch (e) { document.querySelector('main').innerHTML = `<div class="karte schmal"><p class="fehler">${esc(e.message)}</p></div>`; return; }
  $('ueber-name').textContent = status.name;
  if (status.ortHinweis) {
    const k = document.createElement('div'); k.className = 'ort-warnung'; k.textContent = '⚠ ' + status.ortHinweis;
    document.querySelector('main').prepend(k);
  }
  if (!status.eingerichtet) { zeige('einrichtung'); zeigeSchritt(1); return; }
  if (!status.angemeldet) { zeige('anmeldung'); return; }
  await api('daten');
  formularLeeren();
  zeigeTab('fahrt');
})();
