/* vistas/proyecto.js — la carpeta del cliente dentro de su ficha.
 *
 * Aquí el comercial cuenta de qué va el proyecto y sube las fotos de la casa
 * y los documentos. En cuanto hay descripción y una foto, el proyecto entra
 * solo en la cola del Centro de Mando. Cuando allí lo montan, el PDF aparece
 * arriba del todo listo para descargar.
 */

import {h, poner, txt, fechaCorta} from '../util.js';
import * as api from '../api.js';
import {tarjeta, marca, aviso, avisoError, confirmar, cargando} from '../ui.js';
import {tarjetaInstalacion, marcarFoto} from './anotar-foto.js';
import {tarjetaEnviar, tarjetaCambios, tarjetaAceptacion} from './proyecto-extra.js';

const ESTADOS = {
  borrador:     ['Sin pedir', ''],
  pedido:       ['Proyecto pedido', 'aviso'],
  en_curso:     ['En preparación', 'aviso'],
  faltan_datos: ['Falta algo', 'mal'],
  entregado:    ['Proyecto listo', 'bien'],
  enviado:      ['Enviado al cliente', 'bien'],
  cancelado:    ['Cancelado', 'mal']
};

/* 03/12/2026: qué es cada documento (CITE, foto de tejado…). Lo pone el CRM al subirlo; si duda, nada.
   Pulsando la etiqueta se corrige o se quita. */
let tiposDocCache = null;
async function tiposDoc() {
  if (!tiposDocCache) { try { tiposDocCache = (await api.pedir('tiposDoc', {})).tipos || []; } catch (e) { tiposDocCache = []; } }
  return tiposDocCache;
}
function etiquetaTipo(a, alCambiar, sobreFoto) {
  const estilo = sobreFoto
    ? {position: 'absolute', left: '5px', bottom: '5px', maxWidth: 'calc(100% - 10px)', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap',
       background: a.tipo_doc ? 'rgba(23,25,28,.78)' : 'rgba(23,25,28,.35)', color: a.tipo_doc ? '#b4fa1e' : '#fff', border: 0, borderRadius: '999px',
       fontSize: '11px', padding: '2px 8px', cursor: 'pointer', opacity: 1, width: 'auto', height: 'auto', top: 'auto'}
    : {background: a.tipo_doc ? '#f1fadf' : 'transparent', color: a.tipo_doc ? '#3d5c00' : 'var(--gris, #8a8f86)', border: '1px solid ' + (a.tipo_doc ? '#c9e98a' : 'var(--linea, #e3e6dc)'),
       borderRadius: '999px', fontSize: '11.5px', padding: '1px 8px', cursor: 'pointer', whiteSpace: 'nowrap'};
  const b = h('button.zw-tipodoc', {type: 'button', title: a.tipo_doc ? 'Tipo de documento (pulsa para cambiarlo)' : 'Sin identificar (pulsa para ponerlo)', estilo,
    onclick: async e => {
      e.stopPropagation();
      const tipos = await tiposDoc();
      const sel = h('select', {estilo: {fontSize: '12px', maxWidth: '220px'}},
        h('option', {value: ''}, '— Sin identificar —'),
        tipos.map(t => h('option', {value: t.id, selected: t.id === a.tipo_doc}, t.nombre)));
      sel.addEventListener('change', async () => {
        try {
          const r = await api.pedir('guardarTipoArchivo', {id: a.id, tipo_doc: sel.value});
          if (!r.ok) throw new Error(r.error || 'No se ha podido guardar.');
          aviso('Tipo guardado.'); alCambiar && alCambiar();
        } catch (err) { avisoError(err); }
      });
      sel.addEventListener('click', ev => ev.stopPropagation());
      b.replaceWith(sel); sel.focus();
    }}, a.tipo_doc ? (a.tipo_doc_nombre || a.tipo_doc) : '¿qué es?');
  return b;
}

const LADO_MAXIMO = 1600;     // una foto de obra no necesita más
const LADO_MINIATURA = 220;

/* ---------- preparar los archivos antes de mandarlos ---------- */

const leerComoDataURL = f => new Promise((ok, mal) => {
  const l = new FileReader();
  l.onload = () => ok(l.result);
  l.onerror = () => mal(new Error('No se ha podido leer ' + f.name));
  l.readAsDataURL(f);
});

const soloBase64 = d => String(d).slice(String(d).indexOf(',') + 1);

function dibuja(img, lado, calidad) {
  const escala = Math.min(1, lado / Math.max(img.width, img.height));
  const lienzo = document.createElement('canvas');
  lienzo.width = Math.round(img.width * escala);
  lienzo.height = Math.round(img.height * escala);
  lienzo.getContext('2d').drawImage(img, 0, 0, lienzo.width, lienzo.height);
  return lienzo.toDataURL('image/jpeg', calidad);
}

/* Las fotos del móvil pesan varios megas y no hace falta: se reducen aquí,
   en el propio navegador, antes de salir. Así subir desde la obra es rápido
   aunque haya poca cobertura. */
export async function prepara(archivo, clase) {
  const url = await leerComoDataURL(archivo);
  if (!/^image\//.test(archivo.type)) {
    return {clase: clase || 'documento', nombre: archivo.name, mime: archivo.type || 'application/pdf',
            datos: soloBase64(url), miniatura: ''};
  }
  const img = await new Promise((ok, mal) => {
    const i = new Image();
    i.onload = () => ok(i);
    i.onerror = () => mal(new Error('No se ha podido abrir ' + archivo.name));
    i.src = url;
  });
  const grande = dibuja(img, LADO_MAXIMO, 0.82);
  return {clase: clase || 'foto',
          nombre: archivo.name.replace(/\.(heic|heif|png|webp)$/i, '.jpg'),
          mime: 'image/jpeg',
          datos: soloBase64(grande),
          miniatura: dibuja(img, LADO_MINIATURA, 0.55)};
}

/* ---------- abrir y descargar ---------- */

export async function abrirArchivo(a) {
  const r = await api.descargarArchivo(a.id);
  const binario = atob(r.datos);
  const bytes = new Uint8Array(binario.length);
  for (let i = 0; i < binario.length; i++) bytes[i] = binario.charCodeAt(i);
  const url = URL.createObjectURL(new Blob([bytes], {type: r.mime || 'application/octet-stream'}));
  const a2 = document.createElement('a');
  a2.href = url;
  a2.download = r.nombre || 'archivo';
  document.body.appendChild(a2);
  a2.click();
  a2.remove();
  setTimeout(() => URL.revokeObjectURL(url), 30000);
}

/* ---------- la pestaña ---------- */

export function panelProyecto(cliente) {
  const caja = h('div', cargando('Abriendo la carpeta del cliente…'));
  pinta();
  return caja;

  async function pinta() {
    let d;
    try { d = await api.proyectoDe(cliente.id); }
    catch (e) { poner(caja, tarjeta('Proyecto', h('p.nota', txt(e.message)))); return; }

    const proy = d.proyecto || {};
    const archivos = d.archivos || [];
    const fotos = archivos.filter(a => a.clase === 'foto');
    const docs = archivos.filter(a => a.clase === 'documento');
    /* Las facturas van cada una en su sitio, para que quien monta la
       propuesta las encuentre sin abrir todos los documentos. */
    const facturasLuz = archivos.filter(a => a.clase === 'factura_luz');
    const facturasGas = archivos.filter(a => a.clase === 'factura_gas');
    const proyectos = archivos.filter(a => a.clase === 'proyecto');
    /* 01/12/2026: la distribución de las placas, que sí ve el instalador de fotovoltaica. */
    const distribucion = archivos.filter(a => a.clase === 'distribucion_placas');
    /* Solo le llegan a la dirección: el servidor no se los manda a nadie más. */
    const deDireccion = archivos.filter(a => a.clase === 'direccion');
    /* Lo de la obra (apps de subcontratas, 10/11/2026): fotos de las fases,
       pegatinas, legalización, certificados y lo que dirección deja al
       instalador o al cliente. Se gestiona en «Obras de subcontratas». */
    const NOMBRE_OBRA = {obra_foto: 'Foto de obra', foto_antes: 'Antes de la obra', documento_instalador: 'Para el instalador',
      legalizacion: 'Legalización', certificado: 'Certificado', documento_obra: 'Documento de obra', documento_cliente: 'Para el cliente',
      manual: 'Manual', garantia: 'Garantía'};
    const deObra = archivos.filter(a => NOMBRE_OBRA[a.clase]);
    const puedeEntregar = api.puede('editarTodo');
    const [etiqueta, color] = ESTADOS[txt(proy.estado)] || ESTADOS.borrador;

    /* --- el proyecto, cuando ya está hecho --- */
    const entregado = proyectos.length ? tarjeta('Proyecto',
      h('div',
        h('.dato', h('.et', 'Archivo'), h('.v', txt(proyectos[0].nombre))),
        h('.dato', h('.et', 'Entregado'), h('.v', fechaCorta(proy.entregado))),
        txt(proy.enviado) ? h('.dato', h('.et', 'Enviado al cliente'),
          h('.v', fechaCorta(proy.enviado) + ' · ' + txt(proy.enviado).slice(11, 16) +
            (api.persona(proy.enviado_por) ? ' · ' + api.persona(proy.enviado_por).nombre : ''))) : null,
        h('.acciones', {estilo: {marginTop: '10px'}},
          h('button.btn.primario', {onclick: e => conEspera(e, () => abrirArchivo(proyectos[0]))},
            '⤓ Descargar el proyecto'),
          proyectos.length > 1
            ? h('span.nota', 'Hay ' + (proyectos.length - 1) + ' versión(es) anterior(es)')
            : null)),
      {subtitulo: txt(proy.estado) === 'enviado'
        ? 'Enviado al cliente el ' + fechaCorta(proy.enviado) : 'Listo para enviar al cliente'}) : null;

    /* --- control de versiones: todas las versiones del PDF y quién ha tocado qué --- */
    const fh = s => txt(s) ? fechaCorta(txt(s).slice(0, 10)) + ' · ' + txt(s).slice(11, 16) : '—';
    const verOrd = proyectos.slice().sort((a, b) => txt(a.subido).localeCompare(txt(b.subido)));
    const versiones = verOrd.length ? tarjeta('Versiones del proyecto (' + verOrd.length + ')',
      h('ul.zw-docs', verOrd.slice().reverse().map((a, i) => h('li',
        h('span', h('b', 'v' + (verOrd.length - i)), ' · ' + txt(a.nombre).replace(/^ANULADO[^·-]*[·-]\s*/, '') + ' ',
          i === 0 ? marca('VIGENTE', 'bien') : null),
        h('span.nota', [fh(a.subido), api.persona(a.subido_por) ? api.persona(a.subido_por).nombre : '',
                        txt(a.notas)].filter(Boolean).join(' · ')),
        h('button.btn.plano', {title: 'Descargar esta versión',
          onclick: e => conEspera(e, () => abrirArchivo(a))}, '⤓')))),
      {subtitulo: 'Todas las versiones entregadas, con fecha, hora y quién la subió; la de arriba es la vigente'}) : null;
    const historial = d.historial || [];
    const cambios = historial.length ? tarjeta('Historial de cambios (' + historial.length + ')',
      h('ul.zw-docs', historial.map(x => h('li',
        h('span', h('b', txt(x.que)), x.detalle ? ' · ' + txt(x.detalle) : ''),
        h('span.nota', fh(x.fecha) + ' · ' + (txt(x.quien) || '—'))))),
      {subtitulo: 'Quién ha tocado el proyecto y cuándo'}) : null;

    /* --- lo que escribe el comercial --- */
    const texto = h('textarea', {
      placeholder: 'Qué tiene la casa, qué quiere el cliente, qué has visto en la visita: ' +
                   'metros, calefacción actual, cubierta, orientación, consumo, lo que haga falta.',
      estilo: {minHeight: '150px'}
    });
    texto.value = txt(proy.descripcion);

    const guardar = h('button.btn.primario', {onclick: async e => {
      await conEspera(e, async () => {
        const r = await api.guardarProyecto({cliente_id: cliente.id, descripcion: texto.value});
        aviso(r.proyecto && r.proyecto.estado === 'pedido'
          ? 'Guardado. El proyecto ya está pedido al Centro de Mando.'
          : 'Descripción guardada.');
        await pinta();
      });
    }}, 'Guardar descripción');

    /* --- subir fotos y documentos --- */
    const entrada = h('input', {type: 'file', multiple: true,
      accept: 'image/*,application/pdf', estilo: {display: 'none'}});
    const camara = h('input', {type: 'file', accept: 'image/*', capture: 'environment',
      estilo: {display: 'none'}});
    const marcador = h('.nota');

    async function suben(lista, clase) {
      const archivos = Array.from(lista || []);
      if (!archivos.length) return;
      let hechos = 0, fallos = 0;
      for (const f of archivos) {
        marcador.textContent = 'Subiendo ' + (hechos + fallos + 1) + ' de ' + archivos.length + '…';
        try {
          const listo = await prepara(f, clase);
          await api.subirArchivo(Object.assign({cliente_id: cliente.id}, listo));
          hechos++;
        } catch (e) { fallos++; avisoError(e); }
      }
      marcador.textContent = '';
      aviso(hechos + ' archivo(s) subido(s)' + (fallos ? ' · ' + fallos + ' con error' : ''));
      /* Solo se repinta esta pestaña: refrescar la ficha entera devolvería
         al comercial al Resumen y perdería de vista lo que está subiendo. */
      await pinta();
    }
    entrada.addEventListener('change', () => { suben(entrada.files); entrada.value = ''; });
    camara.addEventListener('change', () => { suben(camara.files, 'foto'); camara.value = ''; });

    const subidor = h('.acciones',
      h('button.btn.lima', {onclick: () => entrada.click()}, '+ Fotos de la vivienda'),
      h('button.btn', {onclick: () => camara.click()}, '📷 Hacer una foto'),
      entrada, camara, marcador);

    /* Una zona por cada factura: PDF o foto, con su propio botón. */
    function zonaFactura(titulo, clase, lista, vacio, subtitulo = 'PDF o foto de la factura') {
      const sel = h('input', {type: 'file', multiple: true,
        accept: 'application/pdf,image/*', estilo: {display: 'none'}});
      sel.addEventListener('change', () => { suben(sel.files, clase); sel.value = ''; });
      return tarjeta(titulo + ' (' + lista.length + ')', h('div', {'data-zona': clase},
        lista.length
          ? h('ul.zw-docs', lista.map(doc => h('li',
              h('span', txt(doc.nombre)),
              etiquetaTipo(doc, pinta),
              h('span.nota', fechaCorta(doc.subido)),
              h('button.btn.plano', {onclick: e => conEspera(e, () => abrirArchivo(doc))}, '⤓'),
              h('button.btn.plano', {onclick: e => quitar(e, doc)}, '×'))))
          : h('p.nota', vacio),
        h('.acciones', {estilo: {marginTop: '10px'}},
          h('button.btn.lima', {onclick: () => sel.click()}, '+ Subir ' + titulo.toLowerCase()),
          sel)),
        {subtitulo});
    }

    /* --- galería --- */
    const rejillaFotos = fotos.length
      ? h('.zw-fotos', fotos.map(f => h('.zw-foto',
          f.miniatura ? h('img', {src: f.miniatura, alt: txt(f.nombre), loading: 'lazy'})
                      : h('.sinfoto', '🖼'),
          etiquetaTipo(f, pinta, true),
          h('button.quitar', {title: 'Quitar', onclick: e => quitar(e, f)}, '×'),
          h('button.abrir', {title: 'Marcar indicaciones', estilo: {right: '63px'}, onclick: e => conEspera(e, () => marcarFoto(cliente, f, pinta))}, '✎'),
          h('button.abrir', {title: 'Descargar',
            onclick: e => conEspera(e, () => abrirArchivo(f))}, '⤓'))))
      : h('p.nota', 'Todavía no hay fotos. Sin al menos una, el proyecto no se pide.');

    const listaDocs = docs.length
      ? h('ul.zw-docs', docs.map(doc => h('li',
          h('span', txt(doc.nombre)),
          etiquetaTipo(doc, pinta),
          h('span.nota', fechaCorta(doc.subido)),
          h('button.btn.plano', {onclick: e => conEspera(e, () => abrirArchivo(doc))}, '⤓'),
          h('button.btn.plano', {onclick: e => quitar(e, doc)}, '×'))))
      : h('p.nota', 'Ningún otro documento todavía (catastro, IBI, presupuestos…).');

    async function quitar(e, a) {
      if (!await confirmar('¿Quitar «' + txt(a.nombre) + '»?')) return;
      await conEspera(e, async () => {
        await api.borrarArchivo(a.id);
        await pinta();
      });
    }

    /* --- lo que solo ve la dirección --- */
    const subirProyecto = h('input', {type: 'file', accept: 'application/pdf',
      estilo: {display: 'none'}});
    subirProyecto.addEventListener('change', async () => {
      const f = subirProyecto.files[0];
      subirProyecto.value = '';
      if (!f) return;
      try {
        const url = await leerComoDataURL(f);
        await api.entregarProyecto({cliente_id: cliente.id, nombre: f.name,
          mime: f.type || 'application/pdf', datos: soloBase64(url)});
        aviso('Proyecto entregado. El comercial ya lo tiene en su ficha.');
        await pinta();
      } catch (e) { avisoError(e); }
    });

    /* --- documentos que solo ve la dirección (CAE, dinero, notas internas) --- */
    const subirPrivado = h('input', {type: 'file', multiple: true,
      accept: 'application/pdf,image/*', estilo: {display: 'none'}});
    subirPrivado.addEventListener('change', async () => {
      const lista = Array.from(subirPrivado.files || []);
      subirPrivado.value = '';
      for (const f of lista) {
        try {
          const url = await leerComoDataURL(f);
          await api.subirArchivo({cliente_id: cliente.id, clase: 'direccion', nombre: f.name,
            mime: f.type || 'application/pdf', datos: soloBase64(url), miniatura: ''});
        } catch (e) { avisoError(e); }
      }
      if (lista.length) { aviso('Guardado. Solo lo ve la dirección.'); await pinta(); }
    });
    const privados = puedeEntregar ? tarjeta('🔒 Solo dirección (' + deDireccion.length + ')',
      h('div',
        deDireccion.length
          ? h('ul.zw-docs', deDireccion.map(doc => h('li',
              h('span', txt(doc.nombre)),
              h('span.nota', fechaCorta(doc.subido)),
              h('button.btn.plano', {onclick: e => conEspera(e, () => abrirArchivo(doc))}, '⤓'),
              h('button.btn.plano', {onclick: e => quitar(e, doc)}, '×'))))
          : h('p.nota', 'Nada todavía. Aquí van los CAE con su dinero y lo que no deba ver el comercial.'),
        h('.acciones', {estilo: {marginTop: '10px'}},
          h('button.btn', {onclick: () => subirPrivado.click()}, '🔒 Subir documento solo dirección'),
          subirPrivado)),
      {subtitulo: 'No lo ven comerciales ni captadores'}) : null;

    const direccion = puedeEntregar ? tarjeta('Centro de mando',
      h('div',
        h('p.nota', 'Lo que sube el comercial se guarda en la carpeta del cliente en Drive. ' +
                    'Cuando el proyecto esté montado, súbelo aquí y le llega un aviso.'),
        h('.acciones',
          h('button.btn.primario', {onclick: () => subirProyecto.click()}, '⤒ Subir el PDF del proyecto'),
          subirProyecto,
          txt(proy.estado) === 'pedido'
            ? h('button.btn', {onclick: e => conEspera(e, async () => {
                await api.estadoProyecto(cliente.id, 'en_curso');
                await pinta();
              })}, 'Marcar en preparación')
            : null))) : null;

    /* --- parado porque falta algo: lo primero que se ve --- */
    const faltan = txt(proy.estado) === 'faltan_datos'
      ? tarjeta('Falta esto para poder sacar el proyecto',
          h('div',
            h('ul.zw-faltan', txt(proy.faltan).split(' · ').filter(Boolean)
              .map(x => h('li', x))),
            h('p.nota', {estilo: {marginTop: '10px', marginBottom: 0}},
              'Súbelo aquí abajo o escríbelo en la descripción: en cuanto lo tengas, ' +
              'el proyecto vuelve solo a la cola del Centro de Mando.')),
          {subtitulo: 'Lo pide quien está montando la propuesta'})
      : null;

    poner(caja,
      faltan,
      tarjetaInstalacion(cliente, fotos, pinta),
      entregado,
      tarjetaEnviar(cliente, proy, proyectos[0], pinta),
      tarjetaCambios(cliente, proy, pinta),
      versiones,
      tarjeta('Qué hay que proyectar',
        h('div',
          h('.acciones', {estilo: {marginBottom: '10px'}},
            marca(etiqueta, color),
            txt(proy.pedido) ? h('span.nota', 'Pedido el ' + fechaCorta(proy.pedido)) : null,
            txt(proy.enviado) ? h('span.nota', 'Enviado el ' + fechaCorta(proy.enviado)) : null),
          texto,
          h('.acciones', {estilo: {marginTop: '10px'}}, guardar,
            h('span.nota', 'Con la descripción y una foto, el proyecto se pide solo.'))),
        {subtitulo: 'Lo lee el ingeniero que monta la propuesta'}),
      zonaFactura('Factura de luz', 'factura_luz', facturasLuz,
        'Sube aquí las facturas de la luz (mejor 2 o 3 recientes).'),
      zonaFactura('Factura de gas / combustible', 'factura_gas', facturasGas,
        'Sube aquí las facturas del gas, gasóleo o propano.'),
      zonaFactura('Distribución de las placas', 'distribucion_placas', distribucion,
        'Sube la imagen de cómo van las placas en el tejado (captura de Open Solar).',
        'La ve el instalador de fotovoltaica en su app · nunca el cliente'),
      tarjeta('Fotos de la vivienda (' + fotos.length + ')', h('div', {'data-zona': 'foto'}, subidor, rejillaFotos),
        {subtitulo: 'Tejado, cuadro eléctrico, caldera, radiadores, sitio de la máquina…'}),
      tarjeta('Otros documentos (' + docs.length + ')', listaDocs),
      deObra.length ? tarjeta('Obra · instaladores (' + deObra.length + ')', h('div',
        h('.zw-fotos', deObra.filter(a => a.miniatura).map(f => h('.zw-foto', {title: (NOMBRE_OBRA[f.clase] || '') + (f.notas ? ' · ' + f.notas : '')},
          h('img', {src: f.miniatura, alt: txt(f.notas || f.nombre), loading: 'lazy'}),
          etiquetaTipo(f, pinta, true),
          h('button.abrir', {title: 'Descargar', onclick: e => conEspera(e, () => abrirArchivo(f))}, '⤓')))),
        h('ul.zw-docs', deObra.filter(a => !a.miniatura).map(doc => h('li',
          h('span', NOMBRE_OBRA[doc.clase] + ' · ' + txt(doc.notas || doc.nombre)), etiquetaTipo(doc, pinta), h('span.nota', fechaCorta(doc.subido)),
          h('button.btn.plano', {onclick: e => conEspera(e, () => abrirArchivo(doc))}, '⤓')))),
        api.esDireccion() ? h('.acciones', {estilo: {marginTop: '10px'}}, h('a.btn', {href: '#subcontratas/obras'}, 'Ver en Obras de subcontratas')) : null),
        {subtitulo: 'Lo que suben las subcontratas (también en el Drive, carpeta del cliente › OBRA …)'}) : null,
      tarjetaAceptacion(cliente, archivos, pinta),
      cambios,
      privados,
      direccion);
  }
}

/* Un botón que se desactiva mientras hace lo suyo, para no llamar dos veces. */
async function conEspera(ev, fn) {
  const b = ev && ev.currentTarget;
  if (b) b.disabled = true;
  try { await fn(); }
  catch (e) { avisoError(e); }
  finally { if (b) b.disabled = false; }
}
