<?php
/**
 * Controlador de Nuevos Activos (inventario general)
 * Panel con tarjetas por categoría + gráficas, listado por categoría,
 * crear/editar, carga masiva y auditoría.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/NuevoActivo.php';
require_once __DIR__ . '/../models/CategoriaInventario.php';
require_once __DIR__ . '/../models/Almacen.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/AuthController.php';

class NuevosActivosController {
    private $modelo;
    private $categorias;
    private $almacenes;

    public function __construct() {
        AuthController::verificarAutenticacion();
        $this->modelo = new NuevoActivo();
        $this->categorias = new CategoriaInventario();
        try {
            $this->almacenes = new Almacen();
        } catch (Exception $e) {
            $this->almacenes = null;
        }
    }

    private function listaAlmacenes() {
        try {
            return $this->almacenes ? $this->almacenes->listar() : [];
        } catch (Exception $e) {
            return [];
        }
    }

    private function puedeVer() {
        $rol = $_SESSION['usuario_rol'] ?? '';
        return Usuario::tienePermiso($rol, 'ver_nuevos_activos')
            || Usuario::tienePermiso($rol, 'ver_activos')
            || Usuario::esAdminGeneral($rol);
    }

    /**
     * Solo el super administrador puede crear, editar y eliminar nuevos activos
     * (categorías, activos y carga masiva incluidos).
     */
    private function puedeGestionar() {
        $rol = $_SESSION['usuario_rol'] ?? '';
        return Usuario::tienePermiso($rol, 'crear_nuevos_activos');
    }

    /**
     * El formato de inventario lo generan administrador y super administrador.
     */
    private function puedeGenerarFormato() {
        $rol = $_SESSION['usuario_rol'] ?? '';
        return Usuario::tienePermiso($rol, 'generar_formato_nuevos');
    }

    private function exigirVer() {
        if (!$this->puedeVer()) {
            $_SESSION['mensaje'] = 'No tiene permisos para ver Nuevos Activos';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=dashboard');
            exit;
        }
    }

    private function exigirGestion() {
        if (!$this->puedeGestionar()) {
            $_SESSION['mensaje'] = 'Solo el super administrador puede crear, editar o eliminar activos';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
    }

    private function exigirFormato() {
        if (!$this->puedeGenerarFormato()) {
            $_SESSION['mensaje'] = 'Solo el administrador o super administrador pueden generar el formato de inventario';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
    }

    /** Panel principal: reporte general con tarjetas por grupo + gráficas */
    public function index() {
        $this->exigirVer();
        $reporte = $this->modelo->reporteGeneral();
        $estados = NuevoActivo::estados();
        $puedeGestionar = $this->puedeGestionar();
        $puedeGenerarFormato = $this->puedeGenerarFormato();
        $esAdminGeneral = Usuario::esAdminGeneral($_SESSION['usuario_rol'] ?? '');
        require_once __DIR__ . '/../views/nuevos_activos/index.php';
    }

    /** Listado de activos de una categoría (tabla solicitada) */
    public function categoria($idCategoria) {
        $this->exigirVer();
        $categoria = $this->categorias->obtenerPorId($idCategoria);
        if (!$categoria) {
            $_SESSION['mensaje'] = 'Grupo de activos no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        $filtros = [
            'id_categoria' => (int)$idCategoria,
            'estado' => trim($_GET['estado'] ?? ''),
            'sede' => trim($_GET['sede'] ?? ''),
            'busqueda' => trim($_GET['busqueda'] ?? ''),
            'con_codigo' => trim($_GET['con_codigo'] ?? ''),
        ];
        $pagina = max(1, (int)($_GET['pagina'] ?? 1));
        $porPagina = 10;
        $total = $this->modelo->contar($filtros);
        $totalPaginas = max(1, (int)ceil($total / $porPagina));
        $pagina = min($pagina, $totalPaginas);
        $activos = $this->modelo->listar($filtros + ['limit' => $porPagina, 'offset' => ($pagina - 1) * $porPagina]);
        $conteoAdjuntos = $this->modelo->contarAdjuntosPorActivos(array_column($activos, 'id_nuevo_activo'));
        $estados = NuevoActivo::estados();
        $puedeGestionar = $this->puedeGestionar();
        $puedeGenerarFormato = $this->puedeGenerarFormato();
        $esAdminGeneral = Usuario::esAdminGeneral($_SESSION['usuario_rol'] ?? '');
        require_once __DIR__ . '/../views/nuevos_activos/categoria.php';
    }

    /** Listado general de activos con filtros (usado por indicadores por Dirección) */
    public function listado() {
        $this->exigirVer();
        $filtros = [
            'busqueda' => trim($_GET['busqueda'] ?? ''),
            'estado' => trim($_GET['estado'] ?? ''),
            'sede' => trim($_GET['sede'] ?? ''),
            'id_categoria' => trim($_GET['id_categoria'] ?? ''),
            'direccion' => trim($_GET['direccion'] ?? ''),
            'con_codigo' => trim($_GET['con_codigo'] ?? ''),
        ];
        $pagina = max(1, (int)($_GET['pagina'] ?? 1));
        $porPagina = 10;
        $total = $this->modelo->contar($filtros);
        $totalPaginas = max(1, (int)ceil($total / $porPagina));
        $pagina = min($pagina, $totalPaginas);
        $activos = $this->modelo->listar($filtros + ['limit' => $porPagina, 'offset' => ($pagina - 1) * $porPagina]);
        $conteoAdjuntos = $this->modelo->contarAdjuntosPorActivos(array_column($activos, 'id_nuevo_activo'));
        $estados = NuevoActivo::estados();
        $puedeGestionar = $this->puedeGestionar();
        $puedeGenerarFormato = $this->puedeGenerarFormato();
        $esAdminGeneral = Usuario::esAdminGeneral($_SESSION['usuario_rol'] ?? '');
        $filtrosListado = $filtros;
        $direccionFiltro = trim($_GET['direccion'] ?? '');
        $indicadoresDireccion = null;
        $informeDesde = trim($_GET['desde'] ?? '');
        $informeHasta = trim($_GET['hasta'] ?? '');
        $informeMes = (int)($_GET['mes'] ?? 0);
        $informeAnio = (int)($_GET['anio'] ?? 0);
        if ($direccionFiltro !== '') {
            if ($informeDesde === '' && $informeHasta === '' && $informeMes <= 0 && $informeAnio <= 0) {
                $informeMes = (int)date('n');
                $informeAnio = (int)date('Y');
            }
            $indicadoresDireccion = $this->modelo->obtenerIndicadoresDireccion($direccionFiltro, $informeMes ?: null, $informeAnio ?: null, $informeDesde ?: null, $informeHasta ?: null);
        }
        require_once __DIR__ . '/../views/nuevos_activos/listado.php';
    }

    public function crear() {
        $this->exigirGestion();
        $listaCategorias = $this->categorias->listar();
        $estados = NuevoActivo::estados();
        $idCategoriaPre = (int)($_GET['categoria'] ?? 0);
        require_once __DIR__ . '/../models/TrabajadorResponsable.php';
        $listaTrabajadores = (new TrabajadorResponsable())->listar(['limit' => 2000]);
        $listaAlmacenes = $this->listaAlmacenes();
        require_once __DIR__ . '/../views/nuevos_activos/form.php';
    }

    public function guardar() {
        $this->exigirGestion();
        $idCat = (int)($_POST['id_categoria'] ?? 0);
        $codigo = trim($_POST['codigo'] ?? '');
        $autoCodigo = ($codigo === '');
        $nombre = trim($_POST['nombre'] ?? '');
        $estado = $_POST['estado'] ?? 'operativo';
        if ($idCat <= 0 || !$this->categorias->obtenerPorId($idCat)) {
            $_SESSION['mensaje'] = 'Seleccione un grupo de activos válido.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear');
            exit;
        }
        // El código de inventario es obligatorio: si viene vacío se genera automáticamente
        // al crear el activo con el formato {ABREVIATURA_SEDE}-{NUMERO_AREA}-{ID}
        // (vehículo: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA})
        if ($nombre === '') {
            $_SESSION['mensaje'] = 'El nombre es obligatorio.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear&categoria=' . $idCat);
            exit;
        }
        // El código debe seguir el formato obligatorio: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{ID}
        // (vehículo: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA}). Si viene vacío se genera automáticamente.
        if (!$autoCodigo && !preg_match('/^[A-Z]{2,4}-[0-9]{1,2}-[A-Z0-9]+$/', strtoupper($codigo))) {
            $_SESSION['mensaje'] = 'El código debe seguir el formato obligatorio: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{ID} (p.ej. SO-02-147). Para vehículos: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA} (p.ej. COL-04-BME178).';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear&categoria=' . $idCat);
            exit;
        }
        if (!array_key_exists($estado, NuevoActivo::estados())) $estado = 'operativo';
        if ($codigo !== '' && $this->modelo->existeCodigo($codigo)) {
            $_SESSION['mensaje'] = "El código '$codigo' ya existe.";
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear&categoria=' . $idCat);
            exit;
        }
        $fechaIngreso = $this->normalizarFecha(trim($_POST['fecha_ingreso'] ?? ''));
        if ($fechaIngreso === false) {
            $_SESSION['mensaje'] = 'Fecha de ingreso inválida. Use YYYY-MM-DD.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear&categoria=' . $idCat);
            exit;
        }
        $valor = str_replace(',', '.', trim($_POST['valor'] ?? ''));
        if ($valor !== '' && !is_numeric($valor)) {
            $_SESSION['mensaje'] = 'El valor debe ser numérico.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear&categoria=' . $idCat);
            exit;
        }
        $idAlm = (int)($_POST['id_almacen'] ?? 0);
        if ($estado === 'almacen' && ($idAlm <= 0 || !$this->almacenes || !$this->almacenes->obtenerPorId($idAlm))) {
            $_SESSION['mensaje'] = 'Si el estado es En almacén, seleccione la bodega.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear&categoria=' . $idCat);
            exit;
        }
        if ($estado !== 'almacen') {
            $idAlm = null;
        }
        $this->modelo->id_categoria = $idCat;
        $this->modelo->id_almacen = $idAlm;
        $this->modelo->id_trabajador = $this->validarTrabajador((int)($_POST['id_trabajador'] ?? 0));
        $this->modelo->codigo = $codigo;
        $this->modelo->codigo_serial = trim($_POST['codigo_serial'] ?? '');
        $this->modelo->codigo_placa = trim($_POST['codigo_placa'] ?? '');
        $this->modelo->fecha_ingreso = $fechaIngreso;
        $this->modelo->codigo_cuenta_contable = trim($_POST['codigo_cuenta_contable'] ?? '');
        $this->modelo->codigo_grupo_activo_fijo = trim($_POST['codigo_grupo_activo_fijo'] ?? '');
        $this->modelo->descripcion = trim($_POST['descripcion'] ?? '');
        $this->modelo->valor = $valor === '' ? null : $valor;
        // Campos de depreciación y vida útil
        $this->modelo->fecha_adquisicion = $this->normalizarFecha(trim($_POST['fecha_adquisicion'] ?? ''));
        $this->modelo->vida_util_anos = !empty($_POST['vida_util_anos']) ? (int)$_POST['vida_util_anos'] : null;
        $this->modelo->valor_residual = str_replace(',', '.', trim($_POST['valor_residual'] ?? ''));
        if ($this->modelo->valor_residual !== '' && !is_numeric($this->modelo->valor_residual)) {
            $_SESSION['mensaje'] = 'El valor residual debe ser numérico.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear&categoria=' . $idCat);
            exit;
        }
        $this->modelo->metodo_depreciacion = $_POST['metodo_depreciacion'] ?? 'lineal';
        $this->modelo->depreciacion_acumulada = str_replace(',', '.', trim($_POST['depreciacion_acumulada'] ?? '0'));
        $this->modelo->valor_libro = str_replace(',', '.', trim($_POST['valor_libro'] ?? ''));
        if ($this->modelo->valor_libro !== '' && !is_numeric($this->modelo->valor_libro)) {
            $_SESSION['mensaje'] = 'El valor libro debe ser numérico.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear&categoria=' . $idCat);
            exit;
        }
        $this->modelo->nombre = mb_strtoupper($nombre, 'UTF-8');
        $this->modelo->sede = trim($_POST['sede'] ?? '');
        $this->modelo->estado = $estado;
        $this->modelo->usuario_creacion = $_SESSION['usuario_id'] ?? null;
        $this->modelo->origen_auditoria = 'web';
        try {
            $this->modelo->crear();
            // Generar tabla de depreciación si tiene fecha de adquisición y vida útil
            if ($this->modelo->fecha_adquisicion && $this->modelo->vida_util_anos) {
                $this->modelo->generarTablaDepreciacion($this->modelo->id_nuevo_activo);
            }
            $resAdj = $this->procesarAdjuntos($this->modelo->id_nuevo_activo);
            $_SESSION['mensaje'] = 'Activo creado correctamente' . ($autoCodigo ? ' con código generado automáticamente: ' . $this->modelo->codigo : '') . ($resAdj['subidos'] > 0 ? " ({$resAdj['subidos']} adjunto(s) cargados)" : '');
            if (!empty($resAdj['errores'])) {
                $_SESSION['mensaje'] .= '. Adjuntos omitidos: ' . implode(' ', array_slice($resAdj['errores'], 0, 3));
            }
            $_SESSION['tipo_mensaje'] = !empty($resAdj['errores']) ? 'warning' : 'success';
            header('Location: index.php?action=nuevos_activos&subaction=ver&id=' . $this->modelo->id_nuevo_activo);
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'Error al crear: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear&categoria=' . $idCat);
        }
    }

    public function ver($id) {
        $this->exigirVer();
        $activo = $this->modelo->obtenerPorId($id);
        if (!$activo) {
            $_SESSION['mensaje'] = 'Activo no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        $historial = $this->modelo->obtenerAuditoria(['id_nuevo_activo' => (int)$id, 'limit' => 50]);
        $etiquetas = NuevoActivo::camposAuditables();
        $estados = NuevoActivo::estados();
        $listaAlmacenes = $this->listaAlmacenes();
        $historialDepreciacion = $this->modelo->obtenerHistorialDepreciacion((int)$id);
        require_once __DIR__ . '/../views/nuevos_activos/detalle.php';
    }

    public function editar($id) {
        $this->exigirGestion();
        $activo = $this->modelo->obtenerPorId($id);
        if (!$activo) {
            $_SESSION['mensaje'] = 'Activo no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        $listaCategorias = $this->categorias->listar();
        $estados = NuevoActivo::estados();
        require_once __DIR__ . '/../models/TrabajadorResponsable.php';
        $listaTrabajadores = (new TrabajadorResponsable())->listar(['limit' => 2000]);
        $listaAlmacenes = $this->listaAlmacenes();
        require_once __DIR__ . '/../views/nuevos_activos/form.php';
    }

    public function actualizar($id) {
        $this->exigirGestion();
        $prev = $this->modelo->obtenerPorId($id);
        if (!$prev) {
            $_SESSION['mensaje'] = 'Activo no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        $idCat = (int)($_POST['id_categoria'] ?? $prev['id_categoria']);
        $codigo = trim($_POST['codigo'] ?? $prev['codigo']);
        $nombre = trim($_POST['nombre'] ?? $prev['nombre']);
        $estado = $_POST['estado'] ?? $prev['estado'];
        if (!array_key_exists($estado, NuevoActivo::estados())) $estado = 'operativo';
        if ($codigo === '' || $nombre === '') {
            $_SESSION['mensaje'] = 'Código y nombre son obligatorios.';
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=editar&id=$id");
            exit;
        }
        if ($this->modelo->existeCodigo($codigo, $id)) {
            $_SESSION['mensaje'] = "El código '$codigo' ya existe en otro activo.";
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=editar&id=$id");
            exit;
        }
        $fechaIngreso = $this->normalizarFecha(trim($_POST['fecha_ingreso'] ?? ''));
        if ($fechaIngreso === false) {
            $_SESSION['mensaje'] = 'Fecha de ingreso inválida. Use YYYY-MM-DD.';
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=editar&id=$id");
            exit;
        }
        $valor = str_replace(',', '.', trim($_POST['valor'] ?? ''));
        if ($valor !== '' && !is_numeric($valor)) {
            $_SESSION['mensaje'] = 'El valor debe ser numérico.';
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=editar&id=$id");
            exit;
        }
        $idAlm = (int)($_POST['id_almacen'] ?? 0);
        if ($estado === 'almacen' && ($idAlm <= 0 || !$this->almacenes || !$this->almacenes->obtenerPorId($idAlm))) {
            $_SESSION['mensaje'] = 'Si el estado es En almacén, seleccione la bodega.';
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=editar&id=$id");
            exit;
        }
        if ($estado !== 'almacen') {
            $idAlm = null;
        }
        $this->modelo->id_nuevo_activo = (int)$id;
        $this->modelo->id_categoria = $idCat;
        $this->modelo->id_trabajador = $this->validarTrabajador((int)($_POST['id_trabajador'] ?? 0));
        $this->modelo->id_almacen = $idAlm;
        $this->modelo->codigo = $codigo;
        $this->modelo->codigo_serial = trim($_POST['codigo_serial'] ?? '');
        $this->modelo->codigo_placa = trim($_POST['codigo_placa'] ?? '');
        $this->modelo->fecha_ingreso = $fechaIngreso;
        $this->modelo->codigo_cuenta_contable = trim($_POST['codigo_cuenta_contable'] ?? '');
        $this->modelo->codigo_grupo_activo_fijo = trim($_POST['codigo_grupo_activo_fijo'] ?? '');
        $this->modelo->descripcion = trim($_POST['descripcion'] ?? '');
        $this->modelo->valor = $valor === '' ? null : $valor;
        // Campos de depreciación y vida útil
        $this->modelo->fecha_adquisicion = $this->normalizarFecha(trim($_POST['fecha_adquisicion'] ?? ''));
        $this->modelo->vida_util_anos = !empty($_POST['vida_util_anos']) ? (int)$_POST['vida_util_anos'] : null;
        $this->modelo->valor_residual = str_replace(',', '.', trim($_POST['valor_residual'] ?? ''));
        if ($this->modelo->valor_residual !== '' && !is_numeric($this->modelo->valor_residual)) {
            $_SESSION['mensaje'] = 'El valor residual debe ser numérico.';
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=editar&id=$id");
            exit;
        }
        $this->modelo->metodo_depreciacion = $_POST['metodo_depreciacion'] ?? 'lineal';
        $this->modelo->depreciacion_acumulada = str_replace(',', '.', trim($_POST['depreciacion_acumulada'] ?? '0'));
        $this->modelo->valor_libro = str_replace(',', '.', trim($_POST['valor_libro'] ?? ''));
        if ($this->modelo->valor_libro !== '' && !is_numeric($this->modelo->valor_libro)) {
            $_SESSION['mensaje'] = 'El valor libro debe ser numérico.';
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=editar&id=$id");
            exit;
        }
        $this->modelo->nombre = mb_strtoupper($nombre, 'UTF-8');
        $this->modelo->sede = trim($_POST['sede'] ?? '');
        $this->modelo->estado = $estado;
        $this->modelo->usuario_creacion = $_SESSION['usuario_id'] ?? null;
        $this->modelo->origen_auditoria = 'web';
        // Vehículos: el código de inventario se compone con la placa
        // ({ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA}), eliminando el ID del inventario.
        try {
            $catUpd = $this->categorias->obtenerPorId((int)$idCat);
            $esVehiculoCat = $catUpd && (stripos((string)($catUpd['nombre'] ?? ''), 'flota') !== false || stripos((string)($catUpd['nombre'] ?? ''), 'transporte') !== false);
            if ($esVehiculoCat) {
                $this->modelo->codigo = $this->modelo->generarCodigoFijo();
            }
        } catch (Exception $e) {
            // Si no se puede determinar, se conserva el código enviado
        }
        try {
            $this->modelo->actualizar();
            // Regenerar tabla de depreciación si cambió fecha de adquisición o vida útil
            if ($this->modelo->fecha_adquisicion && $this->modelo->vida_util_anos) {
                $this->modelo->generarTablaDepreciacion((int)$id);
            }
            $resAdj = $this->procesarAdjuntos((int)$id);
            $resAdj = $this->procesarAdjuntos((int)$id);
            $_SESSION['mensaje'] = 'Activo actualizado correctamente' . ($resAdj['subidos'] > 0 ? " ({$resAdj['subidos']} adjunto(s) cargados)" : '');
            if (!empty($resAdj['errores'])) {
                $_SESSION['mensaje'] .= '. Adjuntos omitidos: ' . implode(' ', array_slice($resAdj['errores'], 0, 3));
            }
            $_SESSION['tipo_mensaje'] = !empty($resAdj['errores']) ? 'warning' : 'success';
            header("Location: index.php?action=nuevos_activos&subaction=ver&id=$id");
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'Error al actualizar: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=editar&id=$id");
        }
    }

    public function eliminar($id) {
        // No se permite eliminar activos: solo se puede dar de baja o mover a almacén
        $_SESSION['mensaje'] = 'No está permitido eliminar activos. Use el estado "En baja" o envíelo al almacén.';
        $_SESSION['tipo_mensaje'] = 'warning';
        header('Location: index.php?action=nuevos_activos&subaction=ver&id=' . (int)$id);
        exit;
    }

    /** Subir imágenes/archivos desde la ficha del activo */
    public function subirAdjunto($id) {
        $this->exigirGestion();
        $activo = $this->modelo->obtenerPorId($id);
        if (!$activo) {
            $_SESSION['mensaje'] = 'Activo no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        $res = $this->procesarAdjuntos((int)$id);
        if ($res['subidos'] === 0 && empty($res['errores'])) {
            $_SESSION['mensaje'] = 'Seleccione al menos un archivo para subir.';
            $_SESSION['tipo_mensaje'] = 'error';
        } else {
            $_SESSION['mensaje'] = $res['subidos'] > 0
                ? "Se cargaron {$res['subidos']} archivo(s) correctamente."
                : 'No se pudo cargar ningún archivo.';
            if (!empty($res['errores'])) {
                $_SESSION['mensaje'] .= ' ' . implode(' ', array_slice($res['errores'], 0, 3));
            }
            $_SESSION['tipo_mensaje'] = (!empty($res['errores']) || $res['subidos'] === 0) ? 'warning' : 'success';
        }
        header("Location: index.php?action=nuevos_activos&subaction=ver&id=$id");
    }

    public function eliminarAdjunto($id) {
        $this->exigirGestion();
        $idAdjunto = (int)($_GET['id_adjunto'] ?? 0);
        $activo = $this->modelo->obtenerPorId($id);
        if (!$activo || $idAdjunto <= 0) {
            $_SESSION['mensaje'] = 'Adjunto no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        try {
            $adj = $this->modelo->obtenerAdjuntoPorId($idAdjunto);
            if (!$adj || (int)$adj['id_nuevo_activo'] !== (int)$id) {
                throw new Exception('El adjunto no pertenece a este activo.');
            }
            $this->modelo->eliminarAdjunto($idAdjunto);
            if (!empty($adj['ruta_archivo'])) {
                @unlink(UPLOAD_DIR . $adj['ruta_archivo']);
            }
            $this->modelo->auditarAdjunto((int)$id, $_SESSION['usuario_id'] ?? null, 'eliminar', $adj['nombre_archivo'] ?? '');
            $_SESSION['mensaje'] = 'Adjunto eliminado correctamente';
            $_SESSION['tipo_mensaje'] = 'success';
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'Error al eliminar adjunto: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
        }
        header("Location: index.php?action=nuevos_activos&subaction=ver&id=$id");
    }

    /**
     * Procesa $_FILES['adjuntos'] (múltiple). Devuelve ['subidos'=>int, 'errores'=>[]].
     * Acepta imágenes (jpg/jpeg/png/gif/webp) y documentos (pdf/doc/docx/xls/xlsx).
     */
    private function procesarAdjuntos($idNuevoActivo) {
        $res = ['subidos' => 0, 'errores' => []];
        if (!isset($_FILES['adjuntos']) || empty($_FILES['adjuntos']['name'][0])) {
            return $res;
        }
        $permitidas = array_unique(array_merge(ALLOWED_EXTENSIONS, ['gif', 'webp']));
        $uploadDir = UPLOAD_DIR . 'nuevos_activos/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $files = $_FILES['adjuntos'];
        $total = count($files['name']);
        $descripcion = trim($_POST['descripcion_adjunto'] ?? '');
        $usuarioId = $_SESSION['usuario_id'] ?? null;
        for ($i = 0; $i < $total; $i++) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            $original = $files['name'][$i];
            $tmp = $files['tmp_name'][$i];
            $size = $files['size'][$i] ?? 0;
            $type = $files['type'][$i] ?? '';
            if ($size > UPLOAD_MAX_SIZE) {
                $res['errores'][] = "'$original' supera 10MB.";
                continue;
            }
            $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            if (!in_array($ext, $permitidas, true)) {
                $res['errores'][] = "'$original' tiene extensión no permitida.";
                continue;
            }
            $nuevo = uniqid('nva_' . (int)$idNuevoActivo . '_', true) . '.' . $ext;
            if (!@move_uploaded_file($tmp, $uploadDir . $nuevo)) {
                $res['errores'][] = "No se pudo guardar '$original'.";
                continue;
            }
            try {
                $this->modelo->agregarAdjunto(
                    (int)$idNuevoActivo, $original, 'nuevos_activos/' . $nuevo,
                    $type, $size, $usuarioId, $descripcion
                );
                $this->modelo->auditarAdjunto((int)$idNuevoActivo, $usuarioId, 'subir', $original);
                $res['subidos']++;
            } catch (Exception $e) {
                @unlink($uploadDir . $nuevo);
                $res['errores'][] = "Error en BD con '$original'.";
            }
        }
        return $res;
    }

    public function crearCategoria() {
        $this->exigirGestion();
        require_once __DIR__ . '/../views/nuevos_activos/categoria_form.php';
    }

    public function editarCategoria($id) {
        $this->exigirGestion();
        $categoria = $this->categorias->obtenerPorId($id);
        if (!$categoria) {
            $_SESSION['mensaje'] = 'Grupo de activos no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        require_once __DIR__ . '/../views/nuevos_activos/categoria_form.php';
    }

    public function actualizarCategoria($id) {
        $this->exigirGestion();
        try {
            $this->categorias->actualizar(
                $id,
                $_POST['nombre'] ?? '',
                trim($_POST['descripcion'] ?? ''),
                $_POST['icono'] ?? 'box',
                $_POST['color'] ?? 'primary'
            );
            $_SESSION['mensaje'] = 'Grupo de activos actualizado correctamente';
            $_SESSION['tipo_mensaje'] = 'success';
            header('Location: index.php?action=nuevos_activos');
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'Error al actualizar grupo: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=editar_categoria&id=$id");
        }
    }

    public function eliminarCategoria($id) {
        $this->exigirGestion();
        try {
            $this->categorias->eliminar($id);
            $_SESSION['mensaje'] = 'Grupo de activos eliminado correctamente';
            $_SESSION['tipo_mensaje'] = 'success';
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'No se pudo eliminar: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
        }
        header('Location: index.php?action=nuevos_activos');
    }

    public function guardarCategoria() {
        $this->exigirGestion();
        try {
            $id = $this->categorias->crear(
                $_POST['nombre'] ?? '',
                trim($_POST['descripcion'] ?? ''),
                $_POST['icono'] ?? 'box',
                $_POST['color'] ?? 'primary',
                $_SESSION['usuario_id'] ?? null
            );
            $_SESSION['mensaje'] = 'Grupo de activos creado correctamente';
            $_SESSION['tipo_mensaje'] = 'success';
            header('Location: index.php?action=nuevos_activos&subaction=categoria&id=' . $id);
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'Error al crear grupo: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=crear_categoria');
        }
    }

    public function cargaMasiva() {
        $this->exigirGestion();
        $listaCategorias = $this->categorias->listar();
        require_once __DIR__ . '/../views/nuevos_activos/carga_masiva.php';
    }

    public function procesarCargaMasiva() {
        $this->exigirGestion();
        if (!isset($_FILES['archivo_csv']) || ($_FILES['archivo_csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $_SESSION['mensaje'] = 'Error al subir el archivo CSV.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=carga_masiva');
            return;
        }
        if (($_FILES['archivo_csv']['size'] ?? 0) > UPLOAD_MAX_SIZE) {
            $_SESSION['mensaje'] = 'El archivo supera 10MB.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=carga_masiva');
            return;
        }
        try {
            $resultado = $this->importarCSV($_FILES['archivo_csv']['tmp_name']);
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'Error procesando el archivo: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=carga_masiva');
            return;
        }
        $_SESSION['mensaje'] = "Carga masiva: {$resultado['exitosos']} creados, {$resultado['errores']} con errores (de {$resultado['total_filas']} filas).";
        $_SESSION['tipo_mensaje'] = $resultado['errores'] > 0 ? 'warning' : 'success';
        $_SESSION['detalle_carga_nuevos'] = array_slice($resultado['detalles'], 0, 300);
        $_SESSION['resumen_carga_nuevos'] = $resultado;
        header('Location: index.php?action=nuevos_activos&subaction=carga_masiva');
    }

    /** Devuelve el id del trabajador si existe, o null (sin asociar) */
    private function validarTrabajador($id) {
        if ($id <= 0) return null;
        try {
            require_once __DIR__ . '/../models/TrabajadorResponsable.php';
            $t = (new TrabajadorResponsable())->obtenerPorId($id);
            return $t ? (int)$id : null;
        } catch (Exception $e) {
            return null;
        }
    }

    /** Normaliza fecha YYYY-MM-DD o DD/MM/YYYY a YYYY-MM-DD; '' => null; inválida => false */
    private function normalizarFecha($valor) {
        $valor = trim((string)($valor ?? ''));
        if ($valor === '' || $valor === '0000-00-00') return null;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m)) {
            return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $valor : false;
        }
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $valor, $m)) {
            $d = str_pad($m[1], 2, '0', STR_PAD_LEFT);
            $mo = str_pad($m[2], 2, '0', STR_PAD_LEFT);
            if (!checkdate((int)$mo, (int)$d, (int)$m[3])) return false;
            return "{$m[3]}-{$mo}-{$d}";
        }
        return false;
    }

    private function importarCSV($archivo) {
        $resultado = ['exitosos' => 0, 'errores' => 0, 'omitidos' => 0, 'total_filas' => 0, 'detalles' => []];
        $contenido = @file_get_contents($archivo);
        if ($contenido === false || $contenido === '') throw new Exception('Archivo vacío.');
        if (substr($contenido, 0, 3) === "\xEF\xBB\xBF") $contenido = substr($contenido, 3);
        if (!mb_check_encoding($contenido, 'UTF-8')) $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        $tmp = tempnam(sys_get_temp_dir(), 'nvos_');
        file_put_contents($tmp, $contenido);
        $h = fopen($tmp, 'r');
        $first = fgets($h);
        $delim = ',';
        $max = 0;
        foreach ([',', ';', "\t"] as $d) {
            $n = count(str_getcsv($first, $d));
            if ($n > $max) {
                $max = $n;
                $delim = $d;
            }
        }
        rewind($h);
        $enc = array_map(function ($x) {
            return strtolower(trim($x));
        }, fgetcsv($h, 0, $delim));
        $cols = ['categoria','codigo','codigo_serial','codigo_placa','fecha_ingreso','codigo_cuenta_contable','codigo_grupo_activo_fijo','descripcion','valor','nombre','sede','estado','documento_responsable'];
        $map = [];
        foreach ($cols as $c) {
            $i = array_search($c, $enc, true);
            $map[$c] = ($i !== false) ? $i : null;
        }
        if ($map['nombre'] === null || $map['codigo'] === null || $map['categoria'] === null) {
            fclose($h);
            @unlink($tmp);
            throw new Exception('Faltan columnas obligatorias: categoria, codigo, nombre. Descargue la plantilla.');
        }
        // Mapa clave -> id de categorías
        $cats = $this->categorias->listar(false);
        $catMap = [];
        foreach ($cats as $c) {
            $catMap[strtolower($c['clave'])] = $c['id_categoria'];
            $catMap[strtolower($c['nombre'])] = $c['id_categoria'];
        }
        $estadosValidos = array_keys(NuevoActivo::estados());
        $vistos = [];
        $usuarioId = $_SESSION['usuario_id'] ?? null;
        $linea = 1;
        while (($data = fgetcsv($h, 0, $delim)) !== false) {
            $linea++;
            $vacio = true;
            foreach ($data as $c) {
                if (trim((string)$c) !== '') {
                    $vacio = false;
                    break;
                }
            }
            if ($vacio) {
                $resultado['omitidos']++;
                continue;
            }
            $resultado['total_filas']++;
            $get = function ($col) use ($data, $map) {
                $i = $map[$col];
                if ($i === null || !array_key_exists($i, $data)) return '';
                return trim((string)$data[$i]);
            };
            $catRaw = strtolower($get('categoria'));
            $catRaw = str_replace(' ', '_', $catRaw);
            $idCat = $catMap[$catRaw] ?? null;
            $codigo = $get('codigo');
            $nombre = $get('nombre');
            $estado = strtolower($get('estado'));
            if ($estado === '') $estado = 'operativo';
            if ($nombre === '') {
                $resultado['errores']++;
                $resultado['detalles'][] = "Línea $linea: el nombre es obligatorio.";
                continue;
            }
            // El código puede ir vacío: en ese caso se genera automáticamente al crear el activo
            // con el formato obligatorio {ABREVIATURA_SEDE}-{NUMERO_AREA}-{ID} (vehículo: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA})
            if ($codigo !== '' && !preg_match('/^[A-Z]{2,4}-[0-9]{1,2}-[A-Z0-9]+$/', strtoupper($codigo))) {
                $resultado['errores']++;
                $resultado['detalles'][] = "Línea $linea: código '$codigo' con formato inválido. Use {ABREVIATURA_SEDE}-{NUMERO_AREA}-{ID} (p.ej. SO-02-147). Vehículo: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA} (p.ej. COL-04-BME178).";
                continue;
            }
            if ($idCat === null) {
                $resultado['errores']++;
                $resultado['detalles'][] = "Línea $linea: grupo '$catRaw' no existe. Créelo primero en el panel.";
                continue;
            }
            if (!in_array($estado, $estadosValidos, true)) {
                $resultado['errores']++;
                $resultado['detalles'][] = "Línea $linea: estado inválido '$estado'. Válidos: " . implode(', ', $estadosValidos);
                continue;
            }
            $claveCod = strtolower($codigo);
            if ($codigo !== '' && (isset($vistos[$claveCod]) || $this->modelo->existeCodigo($codigo))) {
                $resultado['errores']++;
                $resultado['detalles'][] = "Línea $linea: código '$codigo' duplicado.";
                continue;
            }
            $fechaIng = $this->normalizarFecha($get('fecha_ingreso'));
            if ($fechaIng === false) {
                $resultado['errores']++;
                $resultado['detalles'][] = "Línea $linea: fecha_ingreso inválida. Use YYYY-MM-DD o DD/MM/YYYY.";
                continue;
            }
            $valorCsv = str_replace(',', '.', $get('valor'));
            if ($valorCsv !== '' && !is_numeric($valorCsv)) {
                $resultado['errores']++;
                $resultado['detalles'][] = "Línea $linea: valor debe ser numérico.";
                continue;
            }
            $idTrabCsv = null;
            $docResp = $get('documento_responsable');
            if ($docResp !== '') {
                try {
                    require_once __DIR__ . '/../models/TrabajadorResponsable.php';
                    $tr = (new TrabajadorResponsable())->obtenerPorDocumento($docResp);
                    if ($tr) {
                        $idTrabCsv = (int)$tr['id_trabajador'];
                    } else {
                        $resultado['errores']++;
                        $resultado['detalles'][] = "Línea $linea: documento_responsable '$docResp' no existe en responsables.";
                        continue;
                    }
                } catch (Exception $e) {
                    $idTrabCsv = null;
                }
            }
            try {
                $this->modelo->limpiarParaImportacion();
                $this->modelo->id_categoria = $idCat;
                $this->modelo->id_trabajador = $idTrabCsv;
                $this->modelo->codigo = $codigo;
                $this->modelo->codigo_serial = $get('codigo_serial');
                $this->modelo->codigo_placa = $get('codigo_placa');
                $this->modelo->fecha_ingreso = $fechaIng;
                $this->modelo->codigo_cuenta_contable = $get('codigo_cuenta_contable');
                $this->modelo->codigo_grupo_activo_fijo = $get('codigo_grupo_activo_fijo');
                $this->modelo->descripcion = $get('descripcion');
                $this->modelo->valor = $valorCsv === '' ? null : $valorCsv;
                $this->modelo->nombre = mb_strtoupper($nombre, 'UTF-8');
                $this->modelo->sede = $get('sede');
                $this->modelo->estado = $estado;
                $this->modelo->usuario_creacion = $usuarioId;
                $this->modelo->origen_auditoria = 'carga_masiva';
                $this->modelo->crear();
                $vistos[$claveCod] = true;
                $resultado['exitosos']++;
            } catch (Exception $e) {
                $resultado['errores']++;
                $resultado['detalles'][] = "Línea $linea ($nombre): " . $e->getMessage();
            }
        }
        fclose($h);
        @unlink($tmp);
        if ($resultado['total_filas'] === 0) throw new Exception('Sin filas de datos.');
        return $resultado;
    }

    /** Formulario del formato de inventario y asignación al colaborador */
    public function formato() {
        $this->exigirFormato();
        $todosActivos = $this->modelo->listar(['limit' => 2000]);
        $estados = NuevoActivo::estados();
        require_once __DIR__ . '/../models/TrabajadorResponsable.php';
        $trabModel = new TrabajadorResponsable();
        $trabajadores = $trabModel->listar();
        $preTrabajador = (int)($_GET['trabajador'] ?? 0);
        // Activos a preseleccionar (p. ej. desde el listado filtrado por Dirección)
        // - Con parametro generar_listado: se toman TODOS los activos que coinciden con los filtros
        // - Con parametro activos: ids concretos separados por coma
        $preIds = [];
        if (!empty($_GET['generar_listado'])) {
            $fGen = [
                'id_categoria' => trim($_GET['id_categoria'] ?? ''),
                'estado' => trim($_GET['estado'] ?? ''),
                'sede' => trim($_GET['sede'] ?? ''),
                'busqueda' => trim($_GET['busqueda'] ?? ''),
                'con_codigo' => trim($_GET['con_codigo'] ?? ''),
                'direccion' => trim($_GET['direccion'] ?? ''),
            ];
            $activosGen = $this->modelo->listar($fGen + ['limit' => 5000]);
            foreach ($activosGen as $a) {
                $preIds[] = (int)$a['id_nuevo_activo'];
            }
        }
        if (empty($preIds) && !empty($_GET['activos'])) {
            foreach (explode(',', (string)$_GET['activos']) as $aid) {
                $aid = (int)$aid;
                if ($aid > 0) $preIds[] = $aid;
            }
        }
        // Si viene de la ficha del trabajador, precargar su control de movimientos
        $movimientosPrevios = [];
        if ($preTrabajador > 0) {
            $tPre = $trabModel->obtenerPorId($preTrabajador);
            if ($tPre) {
                $movimientosPrevios = $tPre['movimientos'] ?? [];
            } else {
                $preTrabajador = 0;
            }
        }
        // Listado de activos: cuando viene de generar_listado se usan los activos filtrados;
        // si viene de un trabajador se listan los activos de ese trabajador.
        $todosActivos = $this->modelo->listar(['limit' => 2000]);
        if (!empty($_GET['generar_listado'])) {
            $todosActivos = $this->modelo->listar($fGen + ['limit' => 5000]);
        } elseif ($preTrabajador > 0) {
            $todosActivos = $this->modelo->listar(['id_trabajador' => (int)$preTrabajador, 'limit' => 2000]);
        }
        require_once __DIR__ . '/../views/nuevos_activos/formato.php';
    }

    /** Datos de un trabajador en JSON para autocompletar el formato */
    public function datosTrabajador($id) {
        $this->exigirFormato();
        require_once __DIR__ . '/../models/TrabajadorResponsable.php';
        $trabModel = new TrabajadorResponsable();
        $t = $trabModel->obtenerPorId($id);
        if (!$t) {
            http_response_code(404);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['error' => 'Trabajador no encontrado']);
            exit;
        }
        $acts = $this->modelo->listarPorTrabajador((int)$id);
        $tiposMov = TrabajadorResponsable::tiposMovimiento();
        $movs = [];
        foreach (($t['movimientos'] ?? []) as $m) {
            $movs[] = [
                'fecha' => $m['fecha'] ?? '',
                'tipo' => $tiposMov[$m['tipo_movimiento'] ?? ''] ?? ($m['tipo_movimiento'] ?? ''),
                'codigo' => ($m['activo_codigo'] ?? '') !== '' ? $m['activo_codigo'] : ($m['codigo_activo'] ?? ''),
                'estado_anterior' => $m['estado_anterior'] ?? '',
                'estado_nuevo' => $m['estado_nuevo'] ?? '',
                'responsable' => $m['responsable'] ?? '',
                'observacion' => $m['observacion'] ?? '',
            ];
        }
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'id_trabajador' => (int)$t['id_trabajador'],
            'nombre_completo' => $t['nombre_completo'],
            'documento_identidad' => $t['documento_identidad'],
            'cargo' => $t['cargo'],
            'dependencia' => $t['dependencia'],
            'direccion' => $t['direccion'] ?? $t['dependencia'],
            'area' => $t['area'] ?? null,
            'tipo_vinculacion' => $t['tipo_vinculacion'],
            'centro_costo' => $t['centro_costo'],
            'fecha_ingreso' => $t['fecha_ingreso'],
            'activos' => array_map(function ($a) {
                return (int)$a['id_nuevo_activo'];
            }, $acts),
            'movimientos' => $movs,
        ]);
        exit;
    }

    /** Procesa el formulario y muestra el formato listo para descargar en PDF */
    public function generarFormato() {
        $this->exigirFormato();
        $sel = $_POST['activos_sel'] ?? [];
        if (!is_array($sel) || empty($sel)) {
            $_SESSION['mensaje'] = 'Seleccione al menos un activo para el formato.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=formato');
            exit;
        }
        $trabajador = [
            'nombre' => trim($_POST['trab_nombre'] ?? ''),
            'documento' => trim($_POST['trab_documento'] ?? ''),
            'cargo' => trim($_POST['trab_cargo'] ?? ''),
            'direccion' => trim($_POST['trab_direccion'] ?? ''),
            'area' => trim($_POST['trab_area'] ?? ''),
            'vinculacion' => trim($_POST['trab_vinculacion'] ?? ''),
            'centro_costo' => trim($_POST['trab_centro_costo'] ?? ''),
            'ingreso' => trim($_POST['trab_ingreso'] ?? ''),
        ];
        if ($trabajador['nombre'] === '' || $trabajador['documento'] === '') {
            $_SESSION['mensaje'] = 'Nombre completo y documento del trabajador son obligatorios.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=formato');
            exit;
        }
        $entregaFecha = $_POST['entrega_fecha'] ?? [];
        $entregaEstado = $_POST['entrega_estado'] ?? [];
        $entregaObs = $_POST['entrega_obs'] ?? [];
        $activos = [];
        foreach ($sel as $idRaw) {
            $id = (int)$idRaw;
            if ($id <= 0) continue;
            $a = $this->modelo->obtenerPorId($id);
            if (!$a) continue;
            $activos[] = [
                'codigo' => $a['codigo'] ?? '',
                'codigo_serial' => $a['codigo_serial'] ?? '',
                'nombre' => $a['nombre'] ?? '',
                'categoria' => $a['categoria_nombre'] ?? '',
                'sede' => $a['sede'] ?? '',
                'valor' => $a['valor'] ?? null,
                'estado' => NuevoActivo::estados()[$a['estado']] ?? ($a['estado'] ?? ''),
                'fecha_entrega' => $entregaFecha[$id] ?? date('Y-m-d'),
                'estado_entrega' => $entregaEstado[$id] ?? '',
                'observacion' => trim($entregaObs[$id] ?? ''),
            ];
        }
        if (empty($activos)) {
            $_SESSION['mensaje'] = 'Los activos seleccionados no existen.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=formato');
            exit;
        }
        // Movimientos (filas paralelas; se omiten las totalmente vacías)
        $movimientos = [];
        $mf = $_POST['mov_fecha'] ?? [];
        $mt = $_POST['mov_tipo'] ?? [];
        $mc = $_POST['mov_codigo'] ?? [];
        $mea = $_POST['mov_est_ant'] ?? [];
        $men = $_POST['mov_est_nuevo'] ?? [];
        $mr = $_POST['mov_resp'] ?? [];
        $mo = $_POST['mov_obs'] ?? [];
        $n = max(count($mf), count($mt), count($mc), count($mea), count($men), count($mr), count($mo));
        for ($i = 0; $i < $n; $i++) {
            $fila = [
                'fecha' => trim($mf[$i] ?? ''),
                'tipo' => trim($mt[$i] ?? ''),
                'codigo' => trim($mc[$i] ?? ''),
                'estado_anterior' => trim($mea[$i] ?? ''),
                'estado_nuevo' => trim($men[$i] ?? ''),
                'responsable' => trim($mr[$i] ?? ''),
                'observacion' => trim($mo[$i] ?? ''),
            ];
            if (implode('', $fila) === '') continue;
            $movimientos[] = $fila;
        }
        $formato = [
            'trabajador' => $trabajador,
            'activos' => $activos,
            'movimientos' => $movimientos,
            'obs_generales' => trim($_POST['obs_generales'] ?? ''),
            'firma_trab_fecha' => trim($_POST['firma_trab_fecha'] ?? ''),
            'responsable' => [
                'nombre' => trim($_POST['resp_nombre'] ?? ''),
                'cargo' => trim($_POST['resp_cargo'] ?? ''),
                'direccion' => trim($_POST['resp_direccion'] ?? ''),
                'fecha' => trim($_POST['resp_fecha'] ?? ''),
            ],
            'generado_por' => $_SESSION['usuario_nombre'] ?? '',
            'resp_direccion' => trim($_POST['resp_direccion'] ?? ''),
        ];
        require_once __DIR__ . '/../views/nuevos_activos/formato_pdf.php';
    }

    /**
     * Genera la imagen PNG con el código de barras (y el número) para imprimir el sticker del activo.
     * GET: index.php?action=nuevos_activos&subaction=codigo_barras&id=<id>
     */
    public function codigoBarras($id = 0) {
        $this->exigirVer();
        $idActivo = (int)$id;
        $activo = $idActivo > 0 ? $this->modelo->obtenerPorId($idActivo) : null;
        $codigo = trim((string)($activo['codigo'] ?? ''));
        if ($codigo === '' && !empty($_GET['codigo'])) {
            $codigo = trim((string)$_GET['codigo']);
        }
        if ($codigo === '') {
            http_response_code(404);
            header('Content-Type: text/plain');
            echo 'Código no encontrado.';
            exit;
        }
        try {
            $img = $this->modelo->generarImagenCodigoBarras($codigo, 300, 100);
        } catch (Exception $e) {
            http_response_code(500);
            header('Content-Type: text/plain');
            echo 'Error al generar código de barras: ' . $e->getMessage();
            exit;
        }
        header('Content-Type: image/png');
        header('Content-Disposition: inline; filename="sticker_' . md5($codigo) . '.png"');
        echo $img;
    }

    /**
     * Página de impresión del sticker: devuelve un HTML con la imagen del código de barras
     * y un botón que dispara el diálogo de impresión del sistema operativo
     * (así la Honeywell PC42t imprime directamente desde el botón de la aplicación).
     * GET: index.php?action=nuevos_activos&subaction=sticker_imprimir&id=<id>
     */
    public function stickerImprimir($id = 0) {
        $this->exigirVer();
        $idActivo = (int)$id;
        $activo = $idActivo > 0 ? $this->modelo->obtenerPorId($idActivo) : null;
        $codigo = trim((string)($activo['codigo'] ?? ''));
        if ($codigo === '') {
            http_response_code(404);
            header('Content-Type: text/plain');
            echo 'Código no encontrado.';
            exit;
        }
        $img = $this->modelo->generarImagenCodigoBarras($codigo, 300, 100);
        $imgBase64 = base64_encode($img);
        $html = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">'
            . '<html xmlns="http://www.w3.org/1999/xhtml"><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8">'
            . '<title>Sticker - Codigo de Barras</title>'
            . '<style>'
            . 'html, body { margin:0; padding:0; background:#111111; }'
            . 'body { display:flex; align-items:center; justify-content:center; min-height:100vh; }'
            . 'img { max-width:100vw; max-height:100vh; object-fit:contain; }'
            . '.print-btn { position:fixed; right:28px; bottom:28px; background:#2563eb; color:#fff; border:0; border-radius:10px; padding:14px 22px; font-size:16px; font-weight:700; cursor:pointer; box-shadow:0 8px 24px rgba(0,0,0,.45); }'
            . '.print-btn:hover { background:#1d4ed8; }'
            . '@media print { .print-btn { display:none !important; } }'
            . '</style></head><body>'
            . '<img src="data:image/png;base64,' . $imgBase64 . '" alt="Sticker codigo de barras" />'

            . '<script>'
            . 'window.addEventListener("load", function () {'
            . '  var b = document.getElementById("btnPrintSticker");'
            . '  if (b) { b.addEventListener("click", function () { window.print(); }); }'
            . '});'
            . '</script>'
            . '</body></html>';
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
    }

    /**
     * Envía el job de impresión directo (Lenguaje DP / Fingerprint) a la impresora Honeywell PC42t
     * para el código de barras (Code 128) del activo. Se conecta por TCP (host/puerto).
     * GET: index.php?action=nuevos_activos&subaction=enviar_dp&id=<id>&host=<ip>&puerto=<puerto>
     */
    public function enviarDP($id = 0, $host = '192.168.1.50', $puerto = 9100) {
        $this->exigirVer();
        $idActivo = (int)$id;
        $activo = $idActivo > 0 ? $this->modelo->obtenerPorId($idActivo) : null;
        $codigo = trim((string)($activo['codigo'] ?? ''));
        if ($codigo === '') {
            http_response_code(404);
            header('Content-Type: text/plain');
            echo 'Código no encontrado.';
            exit;
        }
        // Job DP: comenzar transmisión (XA), posición (FO), datos (FD), fin campo (FS), terminar (XZ)
        $x = 50;
        $y = 50;
        $cmd = "^XA" . "\r\n" . "^FO" . $x . "," . $y . "^FD" . $codigo . "^FS" . "\r\n" . "^XZ" . "\r\n";
        $host = trim((string)$host);
        $puerto = (int)$puerto;
        if ($host === '' || $puerto <= 0) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Parámetros de impresora no válidos. Use host y puerto.']);
            exit;
        }
        $fp = @fsockopen($host, $puerto, 10, $errno, $errstr, 15);
        if (!$fp) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'No se pudo conectar a la impresora: ' . $errstr]);
            exit;
        }
        fwrite($fp, $cmd);
        fflush($fp);
        usleep(300000);
        fclose($fp);
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'printer' => 'Honeywell PC42t', 'codigo' => $codigo, 'host' => $host, 'puerto' => $puerto]);
    }

    /** Panel del Almacén: bodegas y activos con estado 'almacen' */
    public function almacen() {
        $this->exigirVer();
        $idAlmacen = (int)($_GET['almacen'] ?? 0);
        $busqueda = trim($_GET['busqueda'] ?? '');
        $listaAlmacenes = $this->listaAlmacenes();
        if ($idAlmacen > 0 && $this->almacenes && !$this->almacenes->obtenerPorId($idAlmacen)) {
            $idAlmacen = 0;
        }
        $filtros = ['busqueda' => $busqueda];
        if ($idAlmacen > 0) {
            $filtros['id_almacen'] = $idAlmacen;
        }
        $activos = $this->modelo->listarEnAlmacen($filtros);
        $total = $this->modelo->contarEnAlmacen($idAlmacen ?: null);
        $estados = NuevoActivo::estados();
        $puedeGestionar = $this->puedeGestionar();
        require_once __DIR__ . '/../views/nuevos_activos/almacen.php';
    }

    public function crearAlmacen() {
        $this->exigirGestion();
        require_once __DIR__ . '/../views/nuevos_activos/almacen_form.php';
    }

    public function guardarAlmacen() {
        $this->exigirGestion();
        if (!$this->almacenes) {
            $_SESSION['mensaje'] = 'Módulo de almacenes no disponible (ejecute la migración).';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=almacen');
            exit;
        }
        try {
            $this->almacenes->crear(
                $_POST['nombre'] ?? '',
                trim($_POST['descripcion'] ?? ''),
                trim($_POST['responsable'] ?? ''),
                $_SESSION['usuario_id'] ?? null
            );
            $_SESSION['mensaje'] = 'Almacén creado correctamente';
            $_SESSION['tipo_mensaje'] = 'success';
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'Error al crear almacén: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
        }
        header('Location: index.php?action=nuevos_activos&subaction=almacen');
    }

    public function editarAlmacen($id) {
        $this->exigirGestion();
        $almacen = $this->almacenes ? $this->almacenes->obtenerPorId($id) : null;
        if (!$almacen) {
            $_SESSION['mensaje'] = 'Almacén no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=almacen');
            exit;
        }
        require_once __DIR__ . '/../views/nuevos_activos/almacen_form.php';
    }

    public function actualizarAlmacen($id) {
        $this->exigirGestion();
        try {
            $this->almacenes->actualizar(
                $id,
                $_POST['nombre'] ?? '',
                trim($_POST['descripcion'] ?? ''),
                trim($_POST['responsable'] ?? '')
            );
            $_SESSION['mensaje'] = 'Almacén actualizado correctamente';
            $_SESSION['tipo_mensaje'] = 'success';
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'Error al actualizar almacén: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
        }
        header('Location: index.php?action=nuevos_activos&subaction=almacen');
    }

    public function eliminarAlmacen($id) {
        $this->exigirGestion();
        try {
            $this->almacenes->eliminar($id);
            $_SESSION['mensaje'] = 'Almacén eliminado correctamente';
            $_SESSION['tipo_mensaje'] = 'success';
        } catch (Exception $e) {
            $_SESSION['mensaje'] = 'No se pudo eliminar: ' . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'error';
        }
        header('Location: index.php?action=nuevos_activos&subaction=almacen');
    }

    /** Enviar un activo al almacén (estado almacen + bodega) */
    public function enviarAlmacen($id) {
        $this->exigirGestion();
        $activo = $this->modelo->obtenerPorId($id);
        if (!$activo) {
            $_SESSION['mensaje'] = 'Activo no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        $idAlm = (int)($_POST['id_almacen'] ?? 0);
        if ($idAlm <= 0 || !$this->almacenes || !$this->almacenes->obtenerPorId($idAlm)) {
            $_SESSION['mensaje'] = 'Seleccione una bodega válida.';
            $_SESSION['tipo_mensaje'] = 'error';
            header("Location: index.php?action=nuevos_activos&subaction=ver&id=$id");
            exit;
        }
        $this->modelo->enviarAlmacen((int)$id, $idAlm, $_SESSION['usuario_id'] ?? null);
        $_SESSION['mensaje'] = 'Activo enviado al almacén correctamente';
        $_SESSION['tipo_mensaje'] = 'success';
        header("Location: index.php?action=nuevos_activos&subaction=ver&id=$id");
    }

    /** Retirar un activo del almacén (vuelve a operativo) */
    public function retirarAlmacen($id) {
        $this->exigirGestion();
        $activo = $this->modelo->obtenerPorId($id);
        if (!$activo) {
            $_SESSION['mensaje'] = 'Activo no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        $this->modelo->retirarAlmacen((int)$id, $_SESSION['usuario_id'] ?? null);
        $_SESSION['mensaje'] = 'Activo retirado del almacén (ahora operativo)';
        $_SESSION['tipo_mensaje'] = 'success';
        header('Location: index.php?action=nuevos_activos&subaction=almacen');
    }

    /** Auditoría de nuevos activos (quién/qué/cuándo) */
    public function auditoria() {
        $rol = $_SESSION['usuario_rol'] ?? '';
        if (!Usuario::esAdminGeneral($rol)) {
            $_SESSION['mensaje'] = 'La auditoría es solo para administradores.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        require_once __DIR__ . '/../models/Usuario.php';
        $uModel = new Usuario();
        $filtros = [
            'tipo_operacion' => strtoupper(trim($_GET['tipo'] ?? '')),
            'id_usuario' => (int)($_GET['usuario'] ?? 0) ?: '',
            'busqueda' => trim($_GET['busqueda'] ?? ''),
            'fecha_desde' => trim($_GET['desde'] ?? ''),
            'fecha_hasta' => trim($_GET['hasta'] ?? ''),
        ];
        if (!in_array($filtros['tipo_operacion'], ['INSERT', 'UPDATE', 'DELETE'], true)) $filtros['tipo_operacion'] = '';
        $pagina = max(1, (int)($_GET['pagina'] ?? 1));
        $porPagina = 30;
        $total = $this->modelo->contarAuditoria($filtros);
        $totalPaginas = max(1, (int)ceil($total / $porPagina));
        $pagina = min($pagina, $totalPaginas);
        $registros = $this->modelo->obtenerAuditoria($filtros + ['limit' => $porPagina, 'offset' => ($pagina - 1) * $porPagina]);
        $etiquetas = NuevoActivo::camposAuditables();
        $usuariosLista = $uModel->listar();
        require_once __DIR__ . '/../views/nuevos_activos/auditoria.php';
    }

    /** Exporta la auditoría de un activo a Excel/PDF */
    public function exportarAuditoria($id = 0) {
        $this->exigirVer();
        $idActivo = (int)$id;
        $activo = $idActivo > 0 ? $this->modelo->obtenerPorId($idActivo) : null;
        if (!$activo) {
            $_SESSION['mensaje'] = 'Activo no encontrado';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos');
            exit;
        }
        $formato = strtolower(trim($_GET['formato'] ?? 'xls'));
        $registros = $this->modelo->obtenerAuditoriaPorActivo($idActivo);
        $etiquetas = NuevoActivo::camposAuditables();
        $columnas = ['Fecha/Hora', 'Usuario', 'Tipo', 'Campo', 'Valor Anterior', 'Valor Nuevo', 'IP', 'Origen'];
        $filas = [];
        foreach ($registros as $r) {
            $filas[] = [
                !empty($r['fecha_modificacion']) ? date('d/m/Y H:i', strtotime($r['fecha_modificacion'])) : '',
                $r['usuario_nombre'] ?? 'Sistema',
                $r['tipo_operacion'] ?? '',
                $etiquetas[$r['campo_modificado']] ?? ($r['campo_modificado'] ?? ''),
                (string)($r['valor_anterior'] ?? ''),
                (string)($r['valor_nuevo'] ?? ''),
                $r['ip_origen'] ?? '',
                $r['origen'] ?? 'web',
            ];
        }
        $nombre = ($activo['codigo'] ?? ('activo_' . $idActivo));
        $nombreBase = 'auditoria_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $nombre) . '_' . date('Ymd_His');
        $subtitulo = 'Activo: ' . ($activo['nombre'] ?? '') . ' | Código: ' . ($activo['codigo'] ?? 'N/A') . ' | Registros: ' . count($filas);
        if ($formato === 'pdf') {
            $this->enviarPdfHtml('Auditoría del Activo', $subtitulo, $columnas, $filas, ['Activo' => ($activo['nombre'] ?? ''), 'Código' => ($activo['codigo'] ?? 'N/A'), 'Movimientos' => count($filas)]);
        }
        $this->enviarExcelTabla($nombreBase . '.xls', 'Auditoría del Activo', $subtitulo, $columnas, $filas);
    }

    /** Exporta el listado general de auditoría con filtros aplicados */
    public function auditoriaExportar($formato = 'csv') {
        $formato = strtolower(trim($formato));
        if ($formato === 'excel' || $formato === 'xlsx' || $formato === 'csv') $formato = 'xls';
        $rol = $_SESSION['usuario_rol'] ?? '';
        if (!Usuario::esAdminGeneral($rol)) {
            $_SESSION['mensaje'] = 'La auditoría es solo para administradores.';
            $_SESSION['tipo_mensaje'] = 'error';
            header('Location: index.php?action=nuevos_activos&subaction=auditoria');
            exit;
        }
        $filtros = [
            'tipo_operacion' => strtoupper(trim($_GET['tipo'] ?? '')),
            'id_usuario' => (int)($_GET['usuario'] ?? 0) ?: '',
            'busqueda' => trim($_GET['busqueda'] ?? ''),
            'fecha_desde' => trim($_GET['desde'] ?? ''),
            'fecha_hasta' => trim($_GET['hasta'] ?? ''),
        ];
        if (!in_array($filtros['tipo_operacion'], ['INSERT', 'UPDATE', 'DELETE'], true)) $filtros['tipo_operacion'] = '';
        $registros = $this->modelo->obtenerAuditoria($filtros + ['limit' => 10000]);
        $etiquetas = NuevoActivo::camposAuditables();
        $columnas = ['Fecha/Hora', 'Usuario', 'Email', 'Activo', 'Código', 'Categoría', 'Operación', 'Campo', 'Valor Anterior', 'Valor Nuevo', 'Origen'];
        $filas = [];
        foreach ($registros as $r) {
            $filas[] = [
                date('d/m/Y H:i', strtotime($r['fecha_modificacion'] ?? '')),
                $r['usuario_nombre'] ?? '',
                $r['usuario_email'] ?? '',
                $r['activo_nombre'] ?? '',
                $r['activo_codigo'] ?? '',
                $r['categoria_nombre'] ?? '',
                $r['tipo_operacion'] === 'INSERT' ? 'Creación' : ($r['tipo_operacion'] === 'DELETE' ? 'Eliminación' : 'Edición'),
                $etiquetas[$r['campo_modificado']] ?? ($r['campo_modificado'] ?: 'Registro'),
                (string)($r['valor_anterior'] ?? ''),
                (string)($r['valor_nuevo'] ?? ''),
                $r['origen'] ?? 'web',
            ];
        }
        $periodo = [];
        if (!empty($filtros['tipo_operacion'])) $periodo[] = 'Operación: ' . $filtros['tipo_operacion'];
        if (!empty($filtros['fecha_desde']) || !empty($filtros['fecha_hasta'])) $periodo[] = 'Rango: ' . ($filtros['fecha_desde'] ?: '...') . ' a ' . ($filtros['fecha_hasta'] ?: '...');
        if (!empty($filtros['busqueda'])) $periodo[] = 'Búsqueda: ' . $filtros['busqueda'];
        $subtitulo = 'Registros: ' . count($registros) . ($periodo ? ' | ' . implode(' | ', $periodo) : ' | Sin filtros');
        $nombreBase = 'auditoria_activos_' . date('Ymd_His');
        if ($formato === 'pdf') {
            $this->enviarPdfHtml('Auditoría de Activos', $subtitulo, $columnas, $filas, ['Total registros' => count($registros)]);
        }
        $this->enviarExcelTabla($nombreBase . '.xls', 'Auditoría de Activos', $subtitulo, $columnas, $filas);
    }

    private function enviarExcelTabla($nombreArchivo, $titulo, $subtitulo, $columnas, $filas) {
        $safe = function ($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); };
        $html = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
        $html .= '<head><meta charset="UTF-8"><style>
            body{font-family:Calibri,Arial,sans-serif;font-size:11pt;}
            h1{font-size:16pt;color:#1e3a8a;margin:0 0 4px;} .sub{color:#475569;margin:0 0 12px;}
            table{border-collapse:collapse;width:100%;} th,td{border:1px solid #94a3b8;padding:6px 8px;vertical-align:top;}
            th{background:#1e3a8a;color:#fff;font-weight:bold;text-align:left;} tr:nth-child(even){background:#f1f5f9;}
            .num{text-align:right;} .total td{font-weight:bold;background:#dbeafe;}
        </style></head><body>';
        $html .= '<h1>' . $safe($titulo) . '</h1><div class="sub">' . $safe($subtitulo) . '</div>';
        $html .= '<table><thead><tr>';
        foreach ($columnas as $c) $html .= '<th>' . $safe($c) . '</th>';
        $html .= '</tr></thead><tbody>';
        foreach ($filas as $fila) {
            $esTotal = !empty($fila['_total']);
            $html .= '<tr class="' . ($esTotal ? 'total' : '') . '">';
            foreach ($columnas as $i => $c) {
                $val = $fila[$i] ?? '';
                $clase = is_numeric(str_replace([',','.','$',' '], '', (string)$val)) && preg_match('/[0-9]/', (string)$val) ? ' class="num"' : '';
                $html .= '<td' . $clase . '>' . $safe($val) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></body></html>';
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
        header('Cache-Control: no-cache, must-revalidate');
        echo "\xEF\xBB\xBF" . $html;
        exit;
    }

    private function enviarPdfHtml($titulo, $subtitulo, $columnas, $filas, $resumen = []) {
        $safe = function ($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); };
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>' . $safe($titulo) . '</title>';
        echo '<style>
            *{box-sizing:border-box;} body{font-family:Arial,Helvetica,sans-serif;color:#111;margin:24px;font-size:12px;}
            .header{border-bottom:3px solid #1e3a8a;padding-bottom:10px;margin-bottom:14px;display:flex;justify-content:space-between;gap:16px;align-items:flex-start;}
            .brand h1{margin:0;color:#1e3a8a;font-size:22px;} .brand p{margin:4px 0 0;color:#475569;}
            .meta{text-align:right;color:#475569;font-size:11px;}
            .resumen{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 14px;} .kpi{border:1px solid #cbd5e1;border-left:4px solid #2563eb;border-radius:6px;padding:8px 10px;min-width:150px;background:#f8fafc;}
            .kpi .l{font-size:10px;color:#64748b;text-transform:uppercase;} .kpi .v{font-size:16px;font-weight:bold;color:#0f172a;margin-top:2px;}
            table{width:100%;border-collapse:collapse;margin-top:8px;} th,td{border:1px solid #94a3b8;padding:6px 7px;vertical-align:top;}
            th{background:#1e3a8a;color:#fff;text-align:left;font-size:11px;} tr:nth-child(even){background:#f8fafc;} .num{text-align:right;}
            .total td{background:#dbeafe;font-weight:bold;}
            .toolbar{margin-bottom:14px;} .btn{background:#2563eb;color:#fff;border:none;padding:9px 14px;border-radius:6px;cursor:pointer;font-size:13px;margin-right:8px;}
            .btn2{background:#64748b;} .note{margin-top:10px;color:#64748b;font-size:10px;}
            @media print{.toolbar{display:none;} body{margin:10mm;} @page{size:auto;margin:10mm;}}
        </style></head><body>';
        echo '<div class="toolbar"><button class="btn" onclick="window.print()">Imprimir / Guardar como PDF</button><button class="btn btn2" onclick="window.close()">Cerrar</button></div>';
        echo '<div class="header"><div class="brand"><h1>' . $safe($titulo) . '</h1><p>' . $safe($subtitulo) . '</p></div>';
        echo '<div class="meta"><div><strong>ROMA - Sistema de Gestión</strong></div><div>Generado: ' . date('d/m/Y H:i') . '</div><div>Usuario: ' . $safe($_SESSION['usuario_nombre'] ?? '') . '</div></div></div>';
        if (!empty($resumen)) {
            echo '<div class="resumen">';
            foreach ($resumen as $k => $v) echo '<div class="kpi"><div class="l">' . $safe($k) . '</div><div class="v">' . $safe($v) . '</div></div>';
            echo '</div>';
        }
        echo '<table><thead><tr>'; foreach ($columnas as $c) echo '<th>' . $safe($c) . '</th>'; echo '</tr></thead><tbody>';
        if (empty($filas)) {
            echo '<tr><td colspan="' . count($columnas) . '" style="text-align:center;color:#64748b;padding:16px;">Sin datos para los filtros seleccionados.</td></tr>';
        }
        foreach ($filas as $fila) {
            $esTotal = !empty($fila['_total']);
            echo '<tr class="' . ($esTotal ? 'total' : '') . '">';
            foreach ($columnas as $i => $c) {
                $val = $fila[$i] ?? '';
                $clase = is_numeric(str_replace([',','.','$','%',' '], '', (string)$val)) && preg_match('/[0-9]/', (string)$val) ? ' class="num"' : '';
                echo '<td' . $clase . '>' . $safe($val) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table><div class="note">Documento generado por ROMA. Para PDF use la opción "Imprimir / Guardar como PDF" del navegador.</div></body></html>';
        exit;
    }

    /** Informe mensual por Dirección con exportación a Excel */
    public function informeDireccion() {
        $this->exigirVer();
        $direccion = trim($_GET['direccion'] ?? '');
        $mes = (int)($_GET['mes'] ?? 0);
        $anio = (int)($_GET['anio'] ?? 0);
        $desde = trim($_GET['desde'] ?? '');
        $hasta = trim($_GET['hasta'] ?? '');
        // Si no hay rango ni mes/año explícitos, usar mes/año actual por defecto
        if ($desde === '' && $hasta === '' && $mes <= 0 && $anio <= 0) {
            $mes = (int)date('n');
            $anio = (int)date('Y');
        }
        $exportar = (isset($_GET['exportar']) && $_GET['exportar'] === '1');
        $formato = strtolower(trim($_GET['formato'] ?? 'xls'));
        if ($formato === 'excel' || $formato === 'xlsx') $formato = 'xls';
        $direcciones = $this->modelo->listarDirecciones();
        $indicadores = $this->modelo->obtenerIndicadoresDireccion($direccion ?: null, $mes ?: null, $anio ?: null, $desde ?: null, $hasta ?: null);
        $meses = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        $mesNombre = $meses[$mes] ?? '';
        $estados = NuevoActivo::estados();
        if ($exportar) {
            $periodoTxt = ($desde || $hasta) ? (($desde ?: '...') . ' a ' . ($hasta ?: '...')) : (($mesNombre ? $mesNombre . ' ' . $anio : 'Todos los periodos'));
            $periodoArchivo = ($desde || $hasta) ? (($desde ?: 'inicio') . '_a_' . ($hasta ?: 'hoy')) : (($mesNombre ?: 'todos') . '_' . ($anio ?: ''));
            $baseNombre = 'informe_direccion_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', ($direccion ?: 'todas')) . '_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $periodoArchivo);
            $columnas = ['Dirección', 'Periodo', 'Estado', 'Total Activos', 'Valor Total', 'Depreciación Acumulada', 'Valor en Libros'];
            $filas = [];
            foreach (($indicadores['porEstado'] ?? []) as $e) {
                $estadoNombre = $estados[$e['estado']] ?? ($e['estado'] ?? '');
                $filas[] = [
                    $direccion ?: 'Todas',
                    $periodoTxt,
                    $estadoNombre,
                    (int)($e['total'] ?? 0),
                    number_format((float)($e['valor_total'] ?? 0), 2, '.', ','),
                    number_format((float)($e['dep_acumulada'] ?? 0), 2, '.', ','),
                    number_format((float)($e['valor_libro_total'] ?? 0), 2, '.', ','),
                ];
            }
            $t = $indicadores['totales'] ?? [];
            $filas[] = [
                '_total' => true,
                $direccion ?: 'Todas',
                $periodoTxt,
                'TOTALES',
                (int)($t['total_activos'] ?? 0),
                number_format((float)($t['valor_total'] ?? 0), 2, '.', ','),
                number_format((float)($t['dep_total'] ?? 0), 2, '.', ','),
                number_format((float)($t['valor_libro_total'] ?? ($t['vl_total'] ?? 0)), 2, '.', ','),
            ];
            $subtitulo = 'Dirección: ' . ($direccion ?: 'Todas') . ' | Periodo: ' . $periodoTxt;
            $resumen = [
                'Total activos' => (int)($t['total_activos'] ?? 0),
                'Valor total' => '$ ' . number_format((float)($t['valor_total'] ?? 0), 2, ',', '.'),
                'Depreciación acum.' => '$ ' . number_format((float)($t['dep_total'] ?? 0), 2, ',', '.'),
                'Valor en libros' => '$ ' . number_format((float)($t['valor_libro_total'] ?? ($t['vl_total'] ?? 0)), 2, ',', '.'),
            ];
            if ($formato === 'pdf') {
                $this->enviarPdfHtml('Informe de Activos por Dirección', $subtitulo, $columnas, $filas, $resumen);
            }
            $this->enviarExcelTabla($baseNombre . '.xls', 'Informe de Activos por Dirección', $subtitulo, $columnas, $filas);
        }
        require_once __DIR__ . '/../views/nuevos_activos/informe_direccion.php';
    }
}
