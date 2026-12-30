<?php
/* config.php — generado desde apps-script/00_Config.gs por tools/gen_config.js. NO editar a mano: edita el .gs y regenera. */

const VERSION = '1.0.0';
/* Orden de Nando (17/11/2026): a estos usuarios no se les mandan correos
   automáticos de seguimiento ("Faltan cosas por meter", "Tu semana y tus vencidos").
   Siguen recibiendo los avisos de proyecto listo / parado. */
const SIN_CORREOS_SEGUIMIENTO = ['U-000005'];
/* 30/11/2026 (Nando): borrar un cliente entero solo lo pueden hacer Superadmin y Nando. */
const BORRAR_CLIENTE_IDS = ['U-000001', 'U-000004'];
/* Orden de Nando (19/11/2026): los diagramas de Gantt solo los ven Rubén y el superadmin.
   GANTT_GESTORES: además pueden volcar el calendario y resolver órdenes (la sesión del asistente). */
const GANTT_USUARIOS = ['U-000001', 'U-000002'];
const GANTT_GESTORES = ['U-000004'];
/* El calendario FECHAS AEROTERMIA Y FOTOVOLTAICA en el CRM: superadmin, Fernando y Nando (19/11/2026). */
const CALFECHAS_USUARIOS = ['U-000001', 'U-000003', 'U-000004'];
/* 23/11/2026, Nando: «solo a Nando y a superadmin se le indicará por separado todos los proyectos que no se han sacado». */
const SIN_ENVIAR_USUARIOS = ['U-000001', 'U-000004'];
/* 25/11/2026: control de subcontratas y la vista de la gestoría, solo Nando, Fernando y el superadmin. */
const CONTROL_SUB_USUARIOS = ['U-000001', 'U-000003', 'U-000004'];
const NOMBRE_BASE = 'CRM · ZERO WATTIOS — Base de datos';
const HORAS_SESION = 24;   // 18/12/2026, Nando: que la sesión caduque cada 24 horas
const MINUTOS_INACTIVIDAD = 1440;   // 18/12/2026: sin cierre por inactividad antes de las 24 h
const VUELTAS_CLAVE = 4000;
const FALLOS_PARA_BLOQUEO = 5;
const MINUTOS_BLOQUEO = 10;
const MINUTOS_CODIGO = 10;
const FALLOS_CODIGO = 5;
const DIAS_EQUIPO = 90;
const LARGO_CLAVE = 10;

const ROLES = ['superadmin', 'admin', 'comercial', 'captador', 'agente'];

const PERMISOS = [
  "superadmin" => [
    "alcance" => 'todo',
    "finanzas" => true,
    "costes" => true,
    "usuarios" => true,
    "nominasAjenas" => true,
    "partesAjenos" => true,
    "editarTodo" => true,
    "config" => true
  ],
  "admin" => [
    "alcance" => 'todo',
    "finanzas" => true,
    "costes" => true,
    "usuarios" => false,
    "nominasAjenas" => true,
    "partesAjenos" => true,
    "editarTodo" => true,
    "config" => true
  ],
  "comercial" => [
    "alcance" => 'comercial',
    "finanzas" => false,
    "costes" => false,
    "usuarios" => false,
    "nominasAjenas" => false,
    "partesAjenos" => false,
    "editarTodo" => false,
    "config" => false
  ],
  "agente" => [
    "alcance" => 'todo',
    "finanzas" => true,
    "costes" => true,
    "usuarios" => false,
    "nominasAjenas" => false,
    "partesAjenos" => true,
    "editarTodo" => true,
    "config" => false
  ],
  "captador" => [
    "alcance" => 'captador',
    "finanzas" => false,
    "costes" => false,
    "usuarios" => false,
    "nominasAjenas" => false,
    "partesAjenos" => false,
    "editarTodo" => false,
    "config" => false
  ]
];

const ESQUEMA = [
  "USUARIOS" => ['id', 'nombre', 'usuario', 'email', 'telefono', 'rol', 'activo', 'hash', 'salt', 'vueltas', 'intentos', 'bloqueado_hasta', 'bloqueos', 'creado', 'ultimo_acceso', 'debe_cambiar_clave', 'salario_bruto', 'dietas_mes', 'irpf_pct', 'ss_pct', 'comision_fv', 'comision_aero', 'comision_fv_ajustada', 'comision_aero_ajustada', 'comision_captacion_fv', 'comision_captacion_aero', 'responsable_id', 'comision_equipo_fv', 'comision_equipo_aero', 'objetivo_mes', 'jornada_horas', 'fecha_alta', 'color', 'area', 'notas'],
  "CLIENTES" => ['id', 'creado', 'creado_por', 'comercial_id', 'captador_id', 'nombre', 'dni', 'cotitular', 'telefono', 'email', 'direccion', 'municipio', 'cp', 'coordenadas', 'tipo_vivienda', 'regimen', 'm2', 'personas', 'anyo', 'calefaccion', 'gasto_combustible', 'periodo_combustible', 'gasto_luz_mes', 'comercializadora', 'cups', 'potencia_contratada', 'ya_fv', 'interes', 'perfil', 'otros', 'origen', 'estado', 'fecha_estado', 'proxima_accion', 'proxima_fecha', 'etiquetas', 'modificado', 'modificado_por', 'ko_motivo', 'ko_detalle', 'ko_fecha', 'ko_por', 'ko_estado_previo', 'frio_fecha', 'frio_estado_previo', 'frio_motivo', 'comerciales_extra', 'fecha_nacimiento'],
  "OPERACIONES" => ['id', 'cliente_id', 'comercial_id', 'captador_id', 'creado', 'creado_por', 'referencia', 'tipo', 'estado', 'fecha_propuesta', 'fecha_contrato', 'fecha_firma', 'fecha_prevista_instalacion', 'fecha_instalacion', 'fecha_legalizacion', 'forma_pago', 'financiera', 'plazo_meses', 'cuota', 'reserva', 'importe_fv', 'importe_aero', 'importe_bateria', 'importe_cargador', 'importe_extras', 'base', 'iva_pct', 'total', 'ayudas_estimadas', 'cae_estimado', 'paneles_num', 'panel_modelo', 'panel_wp', 'inversor_modelo', 'inversor_kw', 'bateria_kwh', 'bateria_modelo', 'cargador_modelo', 'aero_kw', 'aero_modelo', 'deposito_acs', 'deposito_inercia', 'suelo_radiante', 'tejado', 'precio_ajustado', 'ventas', 'beneficio_no_economico', 'observaciones', 'motivo_perdida', 'modificado', 'modificado_por',
    /* 27/12/2026 (Nando, CRM nuevo): cuándo entró la operación en su fase actual. La pone SIEMPRE el servidor (marcarFechaEstado_, clientes.php).
       «fecha_estado_aprox» = 'si' cuando no se sabe con exactitud (filas anteriores a esta columna: se rellenó con «modificado» o «creado»). No es dinero. */
    'fecha_estado', 'fecha_estado_aprox', 'estructura_tipo', 'bomba_circulacion', 'termostato', 'suministro_fase', 'cuadro_potencia', 'potencia_recomendada'],
  "COBROS" => ['id', 'operacion_id', 'concepto', 'importe', 'fecha_prevista', 'fecha_cobro', 'estado', 'metodo', 'factura_id', 'notas', 'creado', 'creado_por'],
  "FACTURAS" => ['id', 'numero', 'operacion_id', 'cliente_id', 'fecha_emision', 'concepto', 'base', 'iva_pct', 'iva', 'total', 'estado', 'fecha_vencimiento', 'fecha_cobro', 'url', 'emitida_por', 'notas'],
  "GASTOS" => ['id', 'operacion_id', 'categoria', 'proveedor', 'concepto', 'importe', 'iva_pct', 'fecha', 'estado_pago', 'fecha_pago', 'factura_proveedor', 'creado', 'creado_por', 'notas'],
  /* 20/11/2026: facturas escaneadas (PDF, imagen o foto) leídas enteras y contabilizadas (contabilidad.php). Solo dirección. */
  "FACTURAS_DOC" => ['id', 'tipo', 'numero', 'fecha', 'vencimiento', 'emisor', 'emisor_nif', 'receptor', 'receptor_nif', 'concepto', 'base', 'iva_pct', 'iva', 'irpf_pct', 'irpf', 'total', 'cliente_id', 'operacion_id', 'categoria', 'gasto_id', 'factura_id', 'estado_pago', 'fecha_pago', 'archivo_id', 'archivo_nombre', 'mime', 'miniatura', 'texto', 'lineas', 'notas', 'creado', 'creado_por', 'modificado', 'modificado_por', 'medio_pago', 'banco_id', 'casada', 'fecha_casada', 'origen', 'importe_casado', 'revisar', 'sugerencia'],
  /* 20/11/2026: cada trozo de casado factura ↔ movimiento (pagos parciales y transferencias que pagan varias facturas). */
  "MODELOS_FISCALES" => ['id', 'titular', 'modelo', 'ejercicio', 'periodo', 'resultado', 'tipo_resultado', 'fecha_presentacion', 'casillas', 'archivo_id', 'archivo_nombre', 'notas', 'creado', 'creado_por'],
  "TRELLO_COLA" => ['id', 'fecha', 'usuario', 'captacion_id', 'cliente_id', 'tipo', 'detalle', 'estado', 'resultado', 'hecho'],
  "ETIQUETAS" => ['id', 'clave', 'nombre', 'color', 'orden', 'activa', 'creado', 'creado_por'],
  "GESTORIA_ACTIVIDAD" => ['id', 'fecha', 'cuenta_id', 'usuario', 'accion', 'detalle', 'ref', 'reportado'],
  "CASADOS" => ['id', 'factura_doc_id', 'banco_id', 'importe', 'medio', 'fecha', 'notas', 'creado', 'creado_por'],
  "SEGUIMIENTO" => ['id', 'cliente_id', 'operacion_id', 'usuario_id', 'fecha', 'canal', 'nota', 'proximo_paso', 'proxima_fecha', 'estado_resultante', 'origen', 'creado'],
  "CAPTACIONES" => ['id', 'cliente_id', 'captador_id', 'fecha', 'hora_cita', 'estado_cita', 'tecnologia', 'comercial_id', 'resultado', 'fecha_resultado', 'operacion_id', 'interes', 'notas', 'volver_llamar', 'creado', 'proyecto_creado', 'proyecto_enviado', 'reag_motivo', 'reag_detalle', 'reag_por', 'reag_fecha', 'etiquetas'],
  /* 02/11/2026: cada cita reagendada o cancelada (estadísticas) y el histórico de cambios de cada lead. */
  "CITAS_CAMBIOS" => ['id', 'captacion_id', 'cliente_id', 'captador_id', 'comercial_id', 'tipo', 'fecha_antes', 'hora_antes', 'fecha_nueva', 'hora_nueva', 'motivo', 'usuario_id', 'creado'],
  "CAMBIOS" => ['id', 'fecha', 'usuario_id', 'cliente_id', 'entidad', 'entidad_id', 'campo', 'antes', 'despues'],
  "COTIZACIONES" => ['id', 'cliente_id', 'version', 'datos', 'total', 'resumen', 'creado', 'creado_por'],
  /* 13/11/2026: lecturas diarias de las plantas de SolaX Cloud (generación, estado e incidencias), por cliente. */
  "MONITOREO" => ['id', 'fecha', 'cliente_id', 'planta', 'usuario_solax', 'direccion', 'estado', 'red', 'kwp', 'bat_kwh', 'gen_dia', 'carga_dia', 'descarga_dia', 'gen_mes', 'gen_total', 'consumo_dia', 'consumo_total', 'importado_dia', 'importado_mes', 'autoconsumo_mes', 'soc', 'factura_mes_est', 'tarifa_luz', 'incidencia', 'recomendacion', 'datos', 'creado'],
  "TRAMITES" => ['id', 'tipo', 'numero', 'cliente_id', 'nombre', 'direccion', 'poblacion', 'producto', 'estado', 'progreso', 'checklist', 'datos', 'importe', 'fecha_cobro', 'carpeta_id', 'notas', 'creado', 'creado_por', 'modificado', 'modificado_por'],
  "INCIDENCIAS" => ['id', 'creado', 'creado_por', 'fecha', 'titulo', 'detalle', 'cliente_id', 'urgencia', 'estado', 'responsable_id', 'actualizacion', 'bitacora', 'solucion', 'resuelta', 'resuelta_por', 'origen', 'origen_id', 'modificado', 'modificado_por'],
  "PARTES" => ['id', 'fecha', 'usuario_id', 'rol', 'visitas', 'puertas', 'fichas', 'sentadas', 'sentadas_detalle', 'ventas', 'importe_vendido', 'resumen', 'analisis', 'propuestas_aplicadas', 'estado', 'creado', 'modificado'],
  "NOMINAS" => ['id', 'usuario_id', 'periodo', 'bruto', 'dietas', 'comisiones', 'otros', 'bruto_total', 'irpf_pct', 'irpf', 'ss_pct', 'ss', 'neto', 'estado', 'fecha_pago', 'url', 'archivo_id', 'archivo_nombre', 'subida_por', 'subida_fecha', 'detalle', 'notas', 'creado'],
  "JORNADAS" => ['id', 'usuario_id', 'fecha', 'tipo', 'horas', 'dietas', 'comisiones', 'concepto', 'notas'],
  "BANCO" => ['id', 'cuenta', 'fecha', 'concepto', 'importe', 'saldo', 'tipo', 'categoria', 'manual', 'operacion_id', 'cobro_id', 'gasto_id', 'conciliado', 'notas', 'clave', 'creado', 'sin_factura', 'nota_factura'],
  "VACACIONES" => ['id', 'usuario_id', 'anio', 'desde', 'hasta', 'dias', 'tipo', 'estado', 'nota', 'solicitada', 'resuelta_por', 'resuelta_fecha', 'respuesta'],
  "CONFIG" => ['clave', 'valor', 'descripcion'],
  "SESIONES" => ['token', 'usuario_id', 'creado', 'expira', 'agente', 'equipo', 'ultimo_uso'],
  "EQUIPOS" => ['id', 'usuario_id', 'huella', 'agente', 'estado', 'codigo', 'codigo_expira', 'intentos_codigo', 'pendiente', 'creado', 'ultimo_uso'],
  "DIRECTORIO" => ['id', 'ref', 'empresa', 'nombre', 'otros', 'telefono', 'email', 'direccion', 'municipio', 'cp', 'lat', 'lon', 'precision', 'interes', 'situacion', 'etiquetas', 'comerciales', 'n_visitas', 'primera_visita', 'ultima_visita', 'importe', 'producto', 'financiera', 'instalador', 'n_documentos', 'carpeta', 'notas', 'ultima_actividad', 'alta_crm', 'actualizado'],
  "DIR_VISITAS" => ['id', 'ref', 'cliente', 'empresa', 'fecha', 'hora', 'comercial', 'etiquetas', 'tarjeta'],
  "PUERTAS" => ['id', 'lista', 'nota', 'categoria', 'nombre', 'direccion', 'zona', 'fecha', 'hora', 'lat', 'lon', 'alta_crm'],
  "PROYECTOS" => ['id', 'cliente_id', 'descripcion', 'estado', 'faltan', 'carpeta_id', 'archivo_id', 'archivo_nombre', 'creado', 'creado_por', 'pedido', 'pedido_por', 'entregado', 'entregado_por', 'modificado', 'modificado_por', 'notas', 'enviado', 'enviado_por'],
  "ARCHIVOS" => ['id', 'cliente_id', 'proyecto_id', 'clase', 'nombre', 'archivo_id', 'mime', 'bytes', 'miniatura', 'subido_por', 'subido', 'notas', 'obra_id', 'visible_cliente', 'aprobado_por', 'aprobado', 'tipo_doc'],
  "CIFRAS" => ['clave', 'grupo', 'titulo', 'valor', 'unidad', 'meta', 'nota', 'fecha', 'orden', 'actualizado', 'actualizado_por'],
  "TAREAS" => ['id', 'creado', 'creado_por', 'area', 'usuario_id', 'titulo', 'detalle', 'cliente_id', 'importe', 'prioridad', 'vence', 'estado', 'origen', 'origen_id', 'hecho', 'hecho_por', 'modificado', 'modificado_por'],
  "PORTAL_CUENTAS" => ['id', 'tipo', 'usuario', 'nombre', 'email', 'telefono', 'empresa', 'especialidad', 'cliente_id', 'activo', 'hash', 'salt', 'vueltas', 'intentos', 'bloqueado_hasta', 'clave_cambiada', 'ultimo_acceso', 'notas', 'creado', 'creado_por', 'modificado', 'modificado_por'],
  "MENSAJES" => ['id', 'tipo', 'destino_tipo', 'cuenta_id', 'cliente_id', 'obra_id', 'canal', 'destino', 'telefono', 'asunto', 'cuerpo', 'estado', 'creado', 'creado_por', 'revisado', 'revisado_por', 'enviado', 'notas'],
  "DOCS_CONTRATA" => ['id', 'cuenta_id', 'tipo', 'nombre', 'archivo_id', 'mime', 'caduca', 'subido', 'subido_por', 'estado', 'notas'],
  "PORTAL_SESIONES" => ['token', 'cuenta_id', 'creado', 'expira', 'ultimo_uso', 'agente', 'ver_como'],
  "OBRAS" => ['id', 'operacion_id', 'cliente_id', 'contrata_id', 'especialidad', 'estado', 'fecha_prevista', 'llegada', 'salida', 'terminada', 'progreso', 'checklist', 'marcas', 'equipos', 'avisos', 'instrucciones', 'contacto_obra', 'notas_internas', 'creado', 'creado_por', 'modificado', 'modificado_por'],
  "OBRA_EVENTOS" => ['id', 'obra_id', 'fecha', 'cuenta_id', 'autor', 'tipo', 'detalle', 'visible_cliente'],
  "TICKETS" => ['id', 'obra_id', 'cliente_id', 'contrata_id', 'cuenta_id', 'origen', 'titulo', 'detalle', 'prioridad', 'estado', 'creado', 'limite_respuesta', 'limite_resolucion', 'primera_respuesta', 'aviso_respuesta', 'resuelto', 'escalado', 'mensajes', 'incidencia_id', 'modificado'],
  "VISITAS_INSTALADOR" => ['id', 'cliente_id', 'operacion_id', 'contrata_id', 'fecha', 'hora', 'tipo', 'notas', 'estado', 'resultado', 'hecha', 'creado', 'creado_por', 'modificado', 'modificado_por'],
  "GANTT_EVENTOS" => ['id', 'evento_id', 'calendario', 'titulo', 'inicio', 'fin', 'todo_dia', 'tipo', 'especialidad', 'operacion_id', 'cliente_id', 'descripcion', 'color', 'actualizado'],
  "GANTT_ORDENES" => ['id', 'fecha', 'usuario_id', 'usuario', 'texto', 'vista', 'operacion_id', 'estado', 'respuesta', 'resuelta', 'resuelta_por'],
  "LOG" => ['fecha', 'usuario_id', 'usuario', 'accion', 'entidad', 'entidad_id', 'detalle', 'tipo', 'equipo', 'agente', 'ip', 'lugar']
];

const CATALOGO = [
  "estadosCliente" => [['nuevo', 'Nuevo'], ['captado', 'Captado'], ['cita', 'Cita concertada'], ['sentada', 'Sentada realizada'], ['propuesta', 'Propuesta enviada'], ['negociando', 'Negociando'], ['ganado', 'GANADO'], ['perdido', 'Perdido'], ['frio', 'En frío'], ['ko', 'KO · sin interés']],
  "estadosOperacion" => [['propuesta', 'Propuesta'], ['firmada', 'Firmada'], ['financiacion', 'Financiación en estudio'], ['tramite', 'En trámite / licencia'], ['material', 'Material pedido'], ['instalacion', 'En instalación'], ['instalada', 'Instalada'], ['legalizada', 'Legalizada'], ['cerrada', 'Cerrada'], ['cancelada', 'Cancelada']],
  "tiposOperacion" => [['fv', 'Fotovoltaica'], ['aero', 'Aerotermia'], ['fv_aero', 'Fotovoltaica + Aerotermia'], ['bateria', 'Ampliación de baterías'], ['cargador', 'Cargador de vehículo'], ['otro', 'Otro']],
  "estadosCobro" => [['previsto', 'Previsto'], ['emitido', 'Facturado'], ['parcial', 'Cobrado en parte'], ['cobrado', 'Cobrado'], ['vencido', 'Vencido'], ['incobrable', 'Incobrable']],
  "conceptosCobro" => [['firma', '50% a la firma'], ['material', '25% al depósito de material'], ['final', '25% a la finalización'], ['financiacion', 'Liquidación de la financiera'], ['ayuda', 'Ayuda / subvención'], ['cae', 'CAE'], ['otro', 'Otro']],
  "estadosFactura" => [['emitida', 'Emitida'], ['enviada', 'Enviada al cliente'], ['cobrada', 'Cobrada'], ['vencida', 'Vencida'], ['rectificada', 'Rectificada']],
  "categoriasGasto" => [['material_fv', 'Material fotovoltaica'], ['material_aero', 'Material aerotermia'], ['bateria', 'Baterías'], ['montaje', 'Montaje / subcontrata'], ['mano_obra', 'Mano de obra propia'], ['legalizacion', 'Legalización y tasas'], ['gestion', 'Gestión de ayudas'], ['comision', 'Comisión comercial'], ['captacion', 'Comisión de captación'], ['transporte', 'Transporte y dietas'], ['marketing', 'Marketing y marca'], ['administracion', 'Gestoría y administración'], ['estructura', 'Gastos de estructura'], ['otro', 'Otro']],
  "canales" => [['llamada', 'Llamada'], ['whatsapp', 'WhatsApp'], ['email', 'Email'], ['visita', 'Visita'], ['puerta', 'Puerta fría'], ['otro', 'Otro']],
  "estadosCita" => [['confirmada', 'Confirmada'], ['pendiente', 'Pendiente'], ['recontactar', 'Pendiente de reagendar'], ['no_interesa', 'No interesa']],
  "resultadosCaptacion" => [['pendiente', 'Pendiente'], ['sentada', 'Convertida en sentada'], ['venta', 'Acabó en venta'], ['cancelada', 'Cancelada'], ['no_sentada', 'No llegó a sentada'], ['potencial', 'Queda como potencial']],
  "origenes" => [['captacion', 'Captación a puerta'], ['referido', 'Referido'], ['web', 'Web'], ['llamada', 'Llamada entrante'], ['feria', 'Feria / evento'], ['campana', 'Campaña'], ['otro', 'Otro']],
  "tiposJornada" => [['trabajado', 'Trabajado'], ['vacaciones', 'Vacaciones'], ['festivo', 'Festivo'], ['baja', 'Baja'], ['libre', 'Libre']],
  "estadosVacaciones" => [['solicitada', 'Pendiente de aprobar'], ['aprobada', 'Aprobada'], ['denegada', 'Denegada'], ['cancelada', 'Cancelada']],
  "categoriasBanco" => [['cobro_cliente', 'Cobro de cliente'], ['otros_ingresos', 'Otros ingresos'], ['proveedor', 'Proveedores y material'], ['montaje', 'Montaje y subcontrata'], ['nominas', 'Nóminas'], ['seguridad_social', 'Seguridad Social'], ['impuestos', 'Impuestos'], ['servicios', 'Software y servicios'], ['seguros', 'Seguros'], ['banco', 'Comisiones y gastos bancarios'], ['financiacion', 'Préstamos y financiación'], ['traspaso', 'Traspasos entre cuentas'], ['transporte', 'Combustible y transporte'], ['telefonia', 'Teléfono e internet'], ['ropa_epi', 'Ropa de trabajo y EPI'], ['obra', 'Licencias y tasas de obra'], ['dietas', 'Dietas y representación'], ['otros_gastos', 'Otros gastos']],
  "tiposAusencia" => [['vacaciones', 'Vacaciones'], ['asuntos', 'Asuntos propios'], ['sin_sueldo', 'Permiso sin sueldo']]
];

const CONFIG_INICIAL = [['empresa_nombre', 'ZERO WATTIOS INGENIERÍA, S.L.', 'Razón social'], ['empresa_cif', 'B25935073', 'CIF'], ['empresa_direccion', 'Ronda de Poniente 15, Tres Cantos, Madrid', 'Domicilio'], ['empresa_email', 'fernandogarcia@zerowattios.com', 'Correo de contacto'], ['empresa_telefono', '614 883 551', 'Teléfono de contacto'], ['iva_pct', '21', 'IVA por defecto (%)'], ['comision_fv', '400', 'Comisión por fotovoltaica vendida (€)'], ['comision_aero', '400', 'Comisión por aerotermia vendida (€)'], ['comision_fv_ajustada', '200', 'Comisión por fotovoltaica con precio ajustado (€)'], ['comision_aero_ajustada', '200', 'Comisión por aerotermia con precio ajustado (€)'], ['comision_captacion_fv', '400', 'Comisión por captar una fotovoltaica que acaba en venta (€)'], ['comision_captacion_aero', '400', 'Comisión por captar una aerotermia que acaba en venta (€)'], ['comision_equipo_fv', '400', 'Comisión del responsable por cada fotovoltaica que vende su equipo (€)'], ['comision_equipo_aero', '400', 'Comisión del responsable por cada aerotermia que vende su equipo (€)'], ['objetivo_comercial', '6', 'Ventas sencillas al mes por comercial'], ['objetivo_captador', '60', 'Fichas de captación al mes por captador'], ['objetivo_visitas_dia', '40', 'Puertas al día por captador'], ['coste_estructura_mes', '12000', 'Coste fijo mensual de la empresa (€)'], ['dias_vacaciones', '22', 'Días laborables de vacaciones al año por persona'], ['resumen_semanal', 'si', 'Enviar el resumen semanal por correo los viernes (si/no)'], ['directorio_usuarios', 'superadmin,fernando,nando', 'Usuarios que pueden ver el directorio histórico y las puertas, separados por comas'], ['resumen_a', 'fernandogarcia@zerowattios.com', 'Mientras tenga un correo, TODOS los resúmenes van ahí y no a cada persona'], ['dos_pasos', 'si', 'Pedir un código por correo al entrar desde un equipo nuevo. Ponlo en «no» solo si deja a alguien fuera'], ['copia_resumen', '', 'Correo que recibe copia de todos los resúmenes (opcional)'], ['festivos', '', 'Festivos del año, separados por comas (aaaa-mm-dd)'], ['margen_objetivo_pct', '32', 'Margen bruto objetivo (%)'], ['dias_cobro_objetivo', '45', 'Días medios de cobro objetivo'], ['precio_fv_10_12', '9990', 'FV 10-12 paneles (€)'], ['precio_fv_14_16', '10990', 'FV 14-16 paneles (€)'], ['precio_fv_18_20', '11990', 'FV 18-20 paneles (€)'], ['precio_fv_22_24', '12990', 'FV 22-24 paneles (€)'], ['precio_aero_12', '15990', 'Aerotermia 12 kW (€)'], ['precio_aero_16', '16990', 'Aerotermia 16 kW (€)'], ['precio_aero_19', '17990', 'Aerotermia 19 kW (€)'], ['precio_aero_22', '18990', 'Aerotermia 22 kW (€)'], ['precio_aero_saunier_15', '21890', 'Aerotermia Saunier Duval Max ES 15 kW monofásica (€)'], ['precio_bateria_modulo', '2570', 'Módulo de batería 5,3 kWh (€)'], ['precio_cargador', '1870', 'Cargador de vehículo (€)'], ['ficha_dimensionado', 'https://zerowattiosingenieria-bit.github.io/ficha/', 'Ficha de visita'], ['ficha_captacion', 'https://zerowattiosingenieria-bit.github.io/ficha/captacion/', 'Ficha de captación']];

const USUARIOS_INICIALES = [[
  "nombre" => 'Superadmin',
  "usuario" => 'superadmin',
  "rol" => 'superadmin',
  "email" => 'fernandogarciasantos87@gmail.com'
], [
  "nombre" => 'Rubén',
  "usuario" => 'ruben',
  "rol" => 'admin',
  "email" => 'rubenleon@zerowattios.com'
], [
  "nombre" => 'Fernando',
  "usuario" => 'fernando',
  "rol" => 'admin',
  "email" => 'fernandogarcia@zerowattios.com'
], [
  "nombre" => 'Nando',
  "usuario" => 'nando',
  "rol" => 'comercial',
  "email" => 'fernandogarcia@zerowattios.com',
  "nivel" => 'sénior',
  "venta" => 700,
  "equipo" => 400
], [
  "nombre" => 'Rober',
  "usuario" => 'rober',
  "rol" => 'comercial',
  "email" => 'robertopaulino@zerowattios.com',
  "nivel" => 'júnior',
  "venta" => 400,
  "responsable" => 'nando'
], [
  "nombre" => 'Sandra',
  "usuario" => 'sandra',
  "rol" => 'captador',
  "email" => 'sandrabono@zerowattios.com'
], [
  "nombre" => 'Abraham',
  "usuario" => 'abraham',
  "rol" => 'captador',
  "email" => 'abrahamali@zerowattios.com'
]];
