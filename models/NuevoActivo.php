<?php
/**
 * Modelo de Nuevos Activos (inventario general: impresoras, computadores, etc.)
 * Campos: código, código serial, nombre, sede, estado, responsable general/secundario.
 */

require_once __DIR__ . '/../config/database.php';

class NuevoActivo {
    private $conn;
    private $table = 'nuevos_activos';

    public $id_nuevo_activo;
    public $id_categoria;
    public $id_trabajador;
    public $id_almacen;
    public $codigo;
    public $codigo_serial;
    public $codigo_placa;
    public $fecha_ingreso;
    public $codigo_cuenta_contable;
    public $codigo_grupo_activo_fijo;
    public $descripcion;
    public $valor;
    public $nombre;
    public $sede;
    public $estado = 'operativo';
    public $fecha_adquisicion;
    public $vida_util_anos;
    public $valor_residual;
    public $metodo_depreciacion;
    public $depreciacion_acumulada;
    public $valor_libro;
    public $usuario_creacion;
    public $origen_auditoria = 'web';

    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
        if (!$this->conn) {
            throw new Exception("No se pudo establecer conexión con la base de datos");
        }
    }

    public static function estados() {
        return [
            'operativo' => 'Operativo',
            'en_reparacion' => 'En reparación',
            'fuera_servicio' => 'Fuera de servicio',
            'en_baja' => 'En baja',
            'almacen' => 'En almacén',
        ];
    }

    public static function camposAuditables() {
        return [
            'id_categoria' => 'Categoría',
            'id_trabajador' => 'Trabajador responsable',
            'id_almacen' => 'Almacén',
            'codigo' => 'Código',
            'codigo_serial' => 'Código serial',
            'codigo_placa' => 'Código de placa',
            'fecha_ingreso' => 'Fecha de ingreso',
            'codigo_cuenta_contable' => 'Código cuenta contable',
            'codigo_grupo_activo_fijo' => 'Código grupo activo fijo',
            'descripcion' => 'Descripción',
            'valor' => 'Valor',
            'nombre' => 'Nombre',
            'sede' => 'Sede',
            'estado' => 'Estado',
        ];
    }

    private function tablaExiste($tabla) {
        try {
            $st = $this->conn->query("SHOW TABLES LIKE '" . str_replace("'", "", $tabla) . "'");
            return ($st && $st->fetch()) ? true : false;
        } catch (Exception $e) {
            return false;
        }
    }

    private $cacheTablaTrab = null;

    private function tablaTrabajadoresExiste() {
        try {
            if ($this->cacheTablaTrab === null) {
                $st = $this->conn->query("SHOW TABLES LIKE 'trabajadores_responsables'");
                $this->cacheTablaTrab = ($st && $st->fetch()) ? true : false;
            }
            return $this->cacheTablaTrab;
        } catch (Exception $e) {
            return false;
        }
    }

    public function listar($filtros = []) {
        try {
            $conTrab = $this->tablaTrabajadoresExiste();
            $conAlm = $this->tieneColumna('id_almacen') && $this->tablaExiste('almacenes');
            $selectTrab = $conTrab ? ", t.nombre_completo AS trabajador_nombre, t.documento_identidad AS trabajador_documento" : "";
            $joinTrab = $conTrab ? " LEFT JOIN trabajadores_responsables t ON t.id_trabajador = n.id_trabajador" : "";
            $selectAlm = $conAlm ? ", al.nombre AS almacen_nombre" : "";
            $joinAlm = $conAlm ? " LEFT JOIN almacenes al ON al.id_almacen = n.id_almacen" : "";
            $query = "SELECT n.*, c.nombre AS categoria_nombre, c.clave AS categoria_clave, c.icono AS categoria_icono, c.color AS categoria_color
                      $selectTrab $selectAlm
                      FROM {$this->table} n
                      INNER JOIN categorias_inventario c ON c.id_categoria = n.id_categoria
                      $joinTrab $joinAlm
                      WHERE n.activo = 1";
            $params = [];
            if (!empty($filtros['id_categoria'])) {
                $query .= " AND n.id_categoria = :cat";
                $params[':cat'] = (int)$filtros['id_categoria'];
            }
            if (!empty($filtros['estado'])) {
                $query .= " AND n.estado = :est";
                $params[':est'] = $filtros['estado'];
            }
            if (!empty($filtros['sede'])) {
                $query .= " AND n.sede LIKE :sede";
                $params[':sede'] = '%' . $filtros['sede'] . '%';
            }
            if (!empty($filtros['direccion'])) {
                if ($conTrab) {
                    $query .= " AND t.direccion = :dir";
                    $params[':dir'] = $filtros['direccion'];
                } else {
                    // Sin tabla de trabajadores disponible: se filtra por sede textual
                    $query .= " AND n.sede LIKE :sede2";
                    $params[':sede2'] = '%' . $filtros['direccion'] . '%';
                }
            }
            if (!empty($filtros['con_codigo'])) {
                if ($filtros['con_codigo'] === 'sin') {
                    $query .= " AND (n.codigo IS NULL OR n.codigo = '')";
                } elseif ($filtros['con_codigo'] === 'sin_serial') {
                    $query .= " AND (n.codigo_serial IS NULL OR n.codigo_serial = '')";
                } elseif ($filtros['con_codigo'] === 'sin_placa') {
                    $query .= " AND (n.codigo_placa IS NULL OR n.codigo_placa = '')";
                } else {
                    $query .= " AND (n.codigo IS NOT NULL AND n.codigo <> '')";
                }
            }
            if (!empty($filtros['id_trabajador']) && $conTrab) {
                $query .= " AND n.id_trabajador = :trab";
                $params[':trab'] = (int)$filtros['id_trabajador'];
            }
            if (!empty($filtros['id_almacen']) && $conAlm) {
                $query .= " AND n.id_almacen = :alm";
                $params[':alm'] = (int)$filtros['id_almacen'];
            }
            if (!empty($filtros['solo_almacen']) && $this->tieneColumna('estado')) {
                $query .= " AND n.estado = 'almacen'";
            }
            if (!empty($filtros['busqueda'])) {
                $b = '%' . $filtros['busqueda'] . '%';
                $clausulas = ["n.nombre LIKE :b1", "n.codigo LIKE :b2", "n.codigo_serial LIKE :b3"];
                $params[':b1'] = $b;
                $params[':b2'] = $b;
                $params[':b3'] = $b;
                if ($this->tieneColumna('responsable_general')) {
                    $clausulas[] = "n.responsable_general LIKE :b4";
                    $params[':b4'] = $b;
                }
                if ($this->tieneColumna('codigo_placa')) {
                    $clausulas[] = "n.codigo_placa LIKE :b5";
                    $params[':b5'] = $b;
                }
                $query .= " AND (" . implode(" OR ", $clausulas) . ")";
            }
            $query .= " ORDER BY n.fecha_creacion DESC";
            if (!empty($filtros['limit'])) {
                $query .= " LIMIT :limit";
                $params[':limit'] = (int)$filtros['limit'];
                if (isset($filtros['offset'])) {
                    $query .= " OFFSET :offset";
                    $params[':offset'] = (int)$filtros['offset'];
                }
            }
            $stmt = $this->conn->prepare($query);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, in_array($k, [':limit', ':offset', ':cat', ':trab', ':alm'], true) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->execute();
            $res = $stmt->fetchAll();
            return is_array($res) ? $res : [];
        } catch (Exception $e) {
            error_log("NuevoActivo::listar: " . $e->getMessage());
            return [];
        }
    }

    public function contar($filtros = []) {
        try {
            $query = "SELECT COUNT(*) AS total FROM {$this->table} n WHERE n.activo = 1";
            $params = [];
            if (!empty($filtros['id_categoria'])) {
                $query .= " AND n.id_categoria = :cat";
                $params[':cat'] = (int)$filtros['id_categoria'];
            }
            if (!empty($filtros['estado'])) {
                $query .= " AND n.estado = :est";
                $params[':est'] = $filtros['estado'];
            }
            if (!empty($filtros['busqueda'])) {
                $query .= " AND (n.nombre LIKE :b1 OR n.codigo LIKE :b2 OR n.codigo_serial LIKE :b3)";
                $b = '%' . $filtros['busqueda'] . '%';
                $params[':b1'] = $b;
                $params[':b2'] = $b;
                $params[':b3'] = $b;
            }
            if (!empty($filtros['con_codigo'])) {
                if ($filtros['con_codigo'] === 'sin') {
                    $query .= " AND (n.codigo IS NULL OR n.codigo = '')";
                } elseif ($filtros['con_codigo'] === 'sin_serial') {
                    $query .= " AND (n.codigo_serial IS NULL OR n.codigo_serial = '')";
                } elseif ($filtros['con_codigo'] === 'sin_placa') {
                    $query .= " AND (n.codigo_placa IS NULL OR n.codigo_placa = '')";
                } else {
                    $query .= " AND (n.codigo IS NOT NULL AND n.codigo <> '')";
                }
            }
            $stmt = $this->conn->prepare($query);
            foreach ($params as $k => $v) $stmt->bindValue($k, $v);
            $stmt->execute();
            return (int)($stmt->fetch()['total'] ?? 0);
        } catch (Exception $e) {
            return 0;
        }
    }

    public function listarPorTrabajador($idTrabajador) {
        if (!$this->tieneColumna('id_trabajador')) return [];
        return $this->listar(['id_trabajador' => (int)$idTrabajador, 'limit' => 2000]);
    }

    public function listarEnAlmacen($filtros = []) {
        $filtros['solo_almacen'] = true;
        if (empty($filtros['limit'])) {
            $filtros['limit'] = 2000;
        }
        return $this->listar($filtros);
    }

    public function contarEnAlmacen($idAlmacen = null) {
        try {
            $query = "SELECT COUNT(*) AS total FROM {$this->table} n WHERE n.activo = 1 AND n.estado = 'almacen'";
            $params = [];
            if (!empty($idAlmacen) && $this->tieneColumna('id_almacen')) {
                $query .= " AND n.id_almacen = :alm";
                $params[':alm'] = (int)$idAlmacen;
            }
            $stmt = $this->conn->prepare($query);
            foreach ($params as $k => $v) $stmt->bindValue($k, $v, PDO::PARAM_INT);
            $stmt->execute();
            return (int)($stmt->fetch()['total'] ?? 0);
        } catch (Exception $e) {
            return 0;
        }
    }

    /**
     * Enviar un activo al almacén (estado = almacen + bodega).
     */
    public function enviarAlmacen($id, $idAlmacen, $usuarioId) {
        $prev = null;
        try {
            $sp = $this->conn->prepare("SELECT * FROM {$this->table} WHERE id_nuevo_activo = :id LIMIT 1");
            $sp->bindValue(':id', (int)$id, PDO::PARAM_INT);
            $sp->execute();
            $prev = $sp->fetch() ?: null;
        } catch (Exception $e) {
            $prev = null;
        }
        $conAlm = $this->tieneColumna('id_almacen');
        $q = "UPDATE {$this->table} SET estado = 'almacen', "
            . ($conAlm ? "id_almacen = :alm, " : "")
            . "usuario_actualizacion = :u WHERE id_nuevo_activo = :id";
        $s = $this->conn->prepare($q);
        if ($conAlm) {
            $s->bindValue(':alm', (int)$idAlmacen, PDO::PARAM_INT);
        }
        $s->bindValue(':u', $usuarioId ?: null, $usuarioId ? PDO::PARAM_INT : PDO::PARAM_STR);
        $s->bindValue(':id', (int)$id, PDO::PARAM_INT);
        $s->execute();
        $prevUser = $this->usuario_creacion;
        $this->usuario_creacion = $usuarioId;
        $this->auditar('UPDATE', (int)$id, 'estado', $prev['estado'] ?? null, 'almacen');
        if ($conAlm) {
            $this->auditar('UPDATE', (int)$id, 'id_almacen', $prev['id_almacen'] ?? null, (int)$idAlmacen);
        }
        $this->usuario_creacion = $prevUser;
        return true;
    }

    /**
     * Retirar un activo del almacén (vuelve a operativo, sin bodega).
     */
    public function retirarAlmacen($id, $usuarioId) {
        $prev = null;
        try {
            $sp = $this->conn->prepare("SELECT * FROM {$this->table} WHERE id_nuevo_activo = :id LIMIT 1");
            $sp->bindValue(':id', (int)$id, PDO::PARAM_INT);
            $sp->execute();
            $prev = $sp->fetch() ?: null;
        } catch (Exception $e) {
            $prev = null;
        }
        $conAlm = $this->tieneColumna('id_almacen');
        $q = "UPDATE {$this->table} SET estado = 'operativo', "
            . ($conAlm ? "id_almacen = NULL, " : "")
            . "usuario_actualizacion = :u WHERE id_nuevo_activo = :id";
        $s = $this->conn->prepare($q);
        $s->bindValue(':u', $usuarioId ?: null, $usuarioId ? PDO::PARAM_INT : PDO::PARAM_STR);
        $s->bindValue(':id', (int)$id, PDO::PARAM_INT);
        $s->execute();
        $prevUser = $this->usuario_creacion;
        $this->usuario_creacion = $usuarioId;
        $this->auditar('UPDATE', (int)$id, 'estado', $prev['estado'] ?? null, 'operativo');
        if ($conAlm) {
            $this->auditar('UPDATE', (int)$id, 'id_almacen', $prev['id_almacen'] ?? null, 'Retirado del almacén');
        }
        $this->usuario_creacion = $prevUser;
        return true;
    }

    public function obtenerPorId($id) {
        $conTrab = $this->tablaTrabajadoresExiste();
        $conAlm = $this->tieneColumna('id_almacen') && $this->tablaExiste('almacenes');
        $selectTrab = $conTrab ? ", t.nombre_completo AS trabajador_nombre, t.documento_identidad AS trabajador_documento" : "";
        $joinTrab = $conTrab ? " LEFT JOIN trabajadores_responsables t ON t.id_trabajador = n.id_trabajador" : "";
        $selectAlm = $conAlm ? ", al.nombre AS almacen_nombre" : "";
        $joinAlm = $conAlm ? " LEFT JOIN almacenes al ON al.id_almacen = n.id_almacen" : "";
        $q = "SELECT n.*, c.nombre AS categoria_nombre, c.clave AS categoria_clave
              $selectTrab $selectAlm
              FROM {$this->table} n
              INNER JOIN categorias_inventario c ON c.id_categoria = n.id_categoria
              $joinTrab $joinAlm
              WHERE n.id_nuevo_activo = :id AND n.activo = 1 LIMIT 1";
        $s = $this->conn->prepare($q);
        $s->bindValue(':id', (int)$id, PDO::PARAM_INT);
        $s->execute();
        $activo = $s->fetch();
        if ($activo) {
            $activo['adjuntos'] = $this->obtenerAdjuntos($id);
        }
        return $activo;
    }

    private $cacheColumnas = null;

    private function tieneColumna($col) {
        try {
            if ($this->cacheColumnas === null) {
                $st = $this->conn->query("SHOW COLUMNS FROM {$this->table}");
                $cols = $st ? $st->fetchAll(PDO::FETCH_COLUMN, 0) : [];
                $this->cacheColumnas = is_array($cols) ? $cols : [];
            }
            return in_array($col, $this->cacheColumnas, true);
        } catch (Exception $e) {
            return false;
        }
    }

    public function crear() {
        // Los 5 campos nuevos solo se incluyen si la migración ya fue aplicada
        $conNuevos = $this->tieneColumna('fecha_ingreso');
        // El código de inventario es obligatorio: si no se proporciona, se genera automáticamente
        // con el formato de inventario {ABREVIATURA_SEDE}-{NUMERO_AREA}-{ID}
        // (vehículo: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA})
        $autoCodigo = (trim((string)$this->codigo) === '');
        if ($autoCodigo) {
            // Valor provisional (código temporal) mientras se inserta; luego se reemplaza por el definitivo
            $this->codigo = 'TMP-' . date('Y') . '-' . strtoupper(md5(uniqid() . microtime(), false));
        }
        $conTrab = $this->tieneColumna('id_trabajador');
        $conRespSec = $this->tieneColumna('responsable_secundario');
        $conRespGen = $this->tieneColumna('responsable_general');
        $conPlaca = $this->tieneColumna('codigo_placa');
        $conAlm = $this->tieneColumna('id_almacen');
        $q = "INSERT INTO {$this->table}
              (id_categoria, " . ($conTrab ? "id_trabajador, " : "") . ($conAlm ? "id_almacen, " : "") . "codigo, codigo_serial, " . ($conPlaca ? "codigo_placa, " : "") . "nombre, "
              . ($conNuevos ? "fecha_ingreso, fecha_adquisicion, vida_util_anos, valor_residual, metodo_depreciacion, depreciacion_acumulada, valor_libro, codigo_cuenta_contable, codigo_grupo_activo_fijo, descripcion, valor, " : "")
              . "sede, estado, " . ($conRespGen ? "responsable_general, " : "") . ($conRespSec ? "responsable_secundario, " : "") . "usuario_creacion)
              VALUES (:cat, " . ($conTrab ? ":trab, " : "") . ($conAlm ? ":alm, " : "") . ":cod, :ser, " . ($conPlaca ? ":placa, " : "") . ":nom, "
              . ($conNuevos ? ":fing, :fad, :vua, :vr, :md, :da, :vl, :ccc, :cgaf, :desc, :valor, " : "")
              . ":sede, :est, " . ($conRespGen ? ":rg, " : "") . ($conRespSec ? ":rs, " : "") . ":u)";
        $s = $this->conn->prepare($q);
        $s->bindValue(':cat', (int)$this->id_categoria, PDO::PARAM_INT);
        if ($conTrab) {
            $s->bindValue(':trab', !empty($this->id_trabajador) ? (int)$this->id_trabajador : null, !empty($this->id_trabajador) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        if ($conAlm) {
            $s->bindValue(':alm', !empty($this->id_almacen) ? (int)$this->id_almacen : null, !empty($this->id_almacen) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $s->bindValue(':cod', trim($this->codigo));
        $s->bindValue(':ser', trim($this->codigo_serial ?? '') ?: null);
        if ($conPlaca) {
            $s->bindValue(':placa', trim($this->codigo_placa ?? '') ?: null);
        }
        $s->bindValue(':nom', trim($this->nombre));
        if ($conNuevos) {
            $s->bindValue(':fing', $this->fecha_ingreso ?: null);
            $s->bindValue(':fad', $this->fecha_adquisicion ?: null);
            $s->bindValue(':vua', !empty($this->vida_util_anos) ? (int)$this->vida_util_anos : null);
            $s->bindValue(':vr', ($this->valor_residual === '' || $this->valor_residual === null) ? null : $this->valor_residual);
            $s->bindValue(':md', $this->metodo_depreciacion ?: 'lineal');
            $s->bindValue(':da', ($this->depreciacion_acumulada === '' || $this->depreciacion_acumulada === null) ? 0 : $this->depreciacion_acumulada);
            $s->bindValue(':vl', ($this->valor_libro === '' || $this->valor_libro === null) ? null : $this->valor_libro);
            $s->bindValue(':ccc', trim($this->codigo_cuenta_contable ?? '') ?: null);
            $s->bindValue(':cgaf', trim($this->codigo_grupo_activo_fijo ?? '') ?: null);
            $s->bindValue(':desc', trim($this->descripcion ?? '') ?: null);
            $s->bindValue(':valor', ($this->valor === '' || $this->valor === null) ? null : $this->valor);
        }
        $s->bindValue(':sede', trim($this->sede ?? '') ?: null);
        $s->bindValue(':est', $this->estado ?: 'operativo');
        if ($conRespGen) {
            // Compatibilidad con BD sin migrar: la columna existe pero el campo ya no se usa
            $s->bindValue(':rg', null);
        }
        if ($conRespSec) {
            // Compatibilidad con BD sin migrar: la columna existe pero el campo ya no se usa
            $s->bindValue(':rs', null);
        }
        $s->bindValue(':u', $this->usuario_creacion ?: null, $this->usuario_creacion ? PDO::PARAM_INT : PDO::PARAM_STR);
        $s->execute();
        $this->id_nuevo_activo = (int)$this->conn->lastInsertId();
        if ($autoCodigo) {
            // Código fijo automático con el formato de inventario: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{ID}
            // (vehículo: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA})
            $final = $this->generarCodigoFijo($this->id_nuevo_activo);
            $this->codigo = $final;
            try {
                $sUpd = $this->conn->prepare("UPDATE {$this->table} SET codigo = :cod, usuario_actualizacion = :u WHERE id_nuevo_activo = :id");
                $sUpd->bindValue(':cod', $final);
                $sUpd->bindValue(':u', $this->usuario_creacion ?: null, $this->usuario_creacion ? PDO::PARAM_INT : PDO::PARAM_STR);
                $sUpd->bindValue(':id', (int)$this->id_nuevo_activo, PDO::PARAM_INT);
                $sUpd->execute();
            } catch (Exception $e) {
                error_log("NuevoActivo::crear (generacion codigo auto): " . $e->getMessage());
            }
        }
        $this->auditar('INSERT', $this->id_nuevo_activo, 'registro', null, trim($this->nombre) . ' | ' . trim($this->codigo));
        return true;
    }

    public function actualizar() {
        // Snapshot previo para auditoría por campo
        $prev = null;
        try {
            $sp = $this->conn->prepare("SELECT * FROM {$this->table} WHERE id_nuevo_activo = :id LIMIT 1");
            $sp->bindValue(':id', (int)$this->id_nuevo_activo, PDO::PARAM_INT);
            $sp->execute();
            $prev = $sp->fetch() ?: null;
        } catch (Exception $e) {
            $prev = null;
        }

        $conNuevos = $this->tieneColumna('fecha_ingreso');
        $conTrab = $this->tieneColumna('id_trabajador');
        $conRespSec = $this->tieneColumna('responsable_secundario');
        $conRespGen = $this->tieneColumna('responsable_general');
        $conPlaca = $this->tieneColumna('codigo_placa');
        $conAlm = $this->tieneColumna('id_almacen');
        $q = "UPDATE {$this->table} SET id_categoria = :cat, "
              . ($conTrab ? "id_trabajador = :trab, " : "")
              . ($conAlm ? "id_almacen = :alm, " : "")
              . "codigo = :cod, codigo_serial = :ser, "
              . ($conPlaca ? "codigo_placa = :placa, " : "")
              . "nombre = :nom, "
              . ($conNuevos ? "fecha_ingreso = :fing, fecha_adquisicion = :fad, vida_util_anos = :vua, valor_residual = :vr, metodo_depreciacion = :md, depreciacion_acumulada = :da, valor_libro = :vl, codigo_cuenta_contable = :ccc, codigo_grupo_activo_fijo = :cgaf, descripcion = :desc, valor = :valor, " : "")
              . "sede = :sede, estado = :est, "
              . ($conRespGen ? "responsable_general = :rg, " : "")
              . ($conRespSec ? "responsable_secundario = :rs, " : "")
              . "usuario_actualizacion = :u
              WHERE id_nuevo_activo = :id";
        $s = $this->conn->prepare($q);
        $s->bindValue(':cat', (int)$this->id_categoria, PDO::PARAM_INT);
        if ($conTrab) {
            $s->bindValue(':trab', !empty($this->id_trabajador) ? (int)$this->id_trabajador : null, !empty($this->id_trabajador) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        if ($conAlm) {
            $s->bindValue(':alm', !empty($this->id_almacen) ? (int)$this->id_almacen : null, !empty($this->id_almacen) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $s->bindValue(':cod', trim($this->codigo));
        $s->bindValue(':ser', trim($this->codigo_serial ?? '') ?: null);
        if ($conPlaca) {
            $s->bindValue(':placa', trim($this->codigo_placa ?? '') ?: null);
        }
        $s->bindValue(':nom', trim($this->nombre));
        if ($conNuevos) {
            $s->bindValue(':fing', $this->fecha_ingreso ?: null);
            $s->bindValue(':fad', $this->fecha_adquisicion ?: null);
            $s->bindValue(':vua', !empty($this->vida_util_anos) ? (int)$this->vida_util_anos : null);
            $s->bindValue(':vr', ($this->valor_residual === '' || $this->valor_residual === null) ? null : $this->valor_residual);
            $s->bindValue(':md', $this->metodo_depreciacion ?: 'lineal');
            $s->bindValue(':da', ($this->depreciacion_acumulada === '' || $this->depreciacion_acumulada === null) ? 0 : $this->depreciacion_acumulada);
            $s->bindValue(':vl', ($this->valor_libro === '' || $this->valor_libro === null) ? null : $this->valor_libro);
            $s->bindValue(':ccc', trim($this->codigo_cuenta_contable ?? '') ?: null);
            $s->bindValue(':cgaf', trim($this->codigo_grupo_activo_fijo ?? '') ?: null);
            $s->bindValue(':desc', trim($this->descripcion ?? '') ?: null);
            $s->bindValue(':valor', ($this->valor === '' || $this->valor === null) ? null : $this->valor);
        }
        $s->bindValue(':sede', trim($this->sede ?? '') ?: null);
        $s->bindValue(':est', $this->estado ?: 'operativo');
        if ($conRespGen) {
            // Compatibilidad con BD sin migrar: la columna existe pero el campo ya no se usa
            $s->bindValue(':rg', null);
        }
        if ($conRespSec) {
            // Compatibilidad con BD sin migrar: la columna existe pero el campo ya no se usa
            $s->bindValue(':rs', null);
        }
        $s->bindValue(':u', $this->usuario_creacion ?: null, $this->usuario_creacion ? PDO::PARAM_INT : PDO::PARAM_STR);
        $s->bindValue(':id', (int)$this->id_nuevo_activo, PDO::PARAM_INT);
        $s->execute();

        // Auditoría por campo
        $actuales = [
            'id_categoria' => $this->id_categoria,
            'id_trabajador' => !empty($this->id_trabajador) ? (int)$this->id_trabajador : '',
            'id_almacen' => !empty($this->id_almacen) ? (int)$this->id_almacen : '',
            'codigo' => trim($this->codigo),
            'codigo_serial' => trim($this->codigo_serial ?? ''),
            'codigo_placa' => trim($this->codigo_placa ?? ''),
            'fecha_ingreso' => trim($this->fecha_ingreso ?? ''),
            'codigo_cuenta_contable' => trim($this->codigo_cuenta_contable ?? ''),
            'codigo_grupo_activo_fijo' => trim($this->codigo_grupo_activo_fijo ?? ''),
            'descripcion' => trim($this->descripcion ?? ''),
            'valor' => trim((string)($this->valor ?? '')),
            'nombre' => trim($this->nombre),
            'sede' => trim($this->sede ?? ''),
            'estado' => $this->estado,
            // Nota: 'observaciones', 'responsable_secundario' y 'responsable_general'
            // se eliminaron del módulo; solo quedan dirección/área del trabajador.
        ];
        // Campos que solo se auditan si la columna existe en BD
        $soloSiExiste = ['fecha_ingreso','codigo_cuenta_contable','codigo_grupo_activo_fijo','descripcion','valor','id_trabajador','responsable_secundario','responsable_general','codigo_placa','id_almacen'];
        $cambios = 0;
        if (is_array($prev)) {
            foreach ($actuales as $campo => $nuevo) {
                if (!array_key_exists($campo, $prev) && in_array($campo, $soloSiExiste, true)) {
                    continue;
                }
                $ant = trim((string)($prev[$campo] ?? ''));
                if ($ant !== trim((string)$nuevo)) {
                    $this->auditar('UPDATE', $this->id_nuevo_activo, $campo, $prev[$campo] ?? null, $nuevo);
                    $cambios++;
                }
            }
        }
        if ($cambios === 0) {
            $this->auditar('UPDATE', $this->id_nuevo_activo, 'registro', null, 'Guardado sin cambios');
        }
        return true;
    }

    public function eliminar() {
        $prev = $this->obtenerPorId($this->id_nuevo_activo);
        $snap = $prev ? trim(($prev['nombre'] ?? '') . ' | ' . ($prev['codigo'] ?? '')) : null;
        $q = "UPDATE {$this->table} SET activo = 0, usuario_actualizacion = :u WHERE id_nuevo_activo = :id";
        $s = $this->conn->prepare($q);
        $s->bindValue(':u', $this->usuario_creacion ?: null, $this->usuario_creacion ? PDO::PARAM_INT : PDO::PARAM_STR);
        $s->bindValue(':id', (int)$this->id_nuevo_activo, PDO::PARAM_INT);
        $s->execute();
        $this->auditar('DELETE', $this->id_nuevo_activo, 'registro', $snap, 'Activo dado de baja (eliminado lógico)');
        return true;
    }

    private function auditar($tipo, $id, $campo = null, $anterior = null, $nuevo = null) {
        try {
            $q = "INSERT INTO nuevos_activos_auditoria
                  (id_nuevo_activo, campo_modificado, valor_anterior, valor_nuevo, usuario_modificacion, tipo_operacion, origen)
                  VALUES (:id, :campo, :ant, :nue, :u, :tipo, :origen)";
            $s = $this->conn->prepare($q);
            $s->bindValue(':id', (int)$id, PDO::PARAM_INT);
            $s->bindValue(':campo', $campo);
            $s->bindValue(':ant', $anterior !== null ? (string)$anterior : null);
            $s->bindValue(':nue', $nuevo !== null ? (string)$nuevo : null);
            $s->bindValue(':u', $this->usuario_creacion ?: null, $this->usuario_creacion ? PDO::PARAM_INT : PDO::PARAM_STR);
            $s->bindValue(':tipo', $tipo);
            $s->bindValue(':origen', $this->origen_auditoria ?: 'web');
            $s->execute();
        } catch (Exception $e) {
            error_log("NuevoActivo::auditar: " . $e->getMessage());
        }
    }

    public function obtenerAuditoria($filtros = []) {
        try {
            $q = "SELECT a.*, u.nombre AS usuario_nombre, u.email AS usuario_email,
                         n.nombre AS activo_nombre, n.codigo AS activo_codigo, n.activo AS activo_vigente,
                         c.nombre AS categoria_nombre
                  FROM nuevos_activos_auditoria a
                  LEFT JOIN usuarios u ON u.id_usuario = a.usuario_modificacion
                  LEFT JOIN nuevos_activos n ON n.id_nuevo_activo = a.id_nuevo_activo
                  LEFT JOIN categorias_inventario c ON c.id_categoria = n.id_categoria
                  WHERE 1=1";
            $p = [];
            if (!empty($filtros['id_nuevo_activo'])) {
                $q .= " AND a.id_nuevo_activo = :nid";
                $p[':nid'] = (int)$filtros['id_nuevo_activo'];
            }
            if (!empty($filtros['tipo_operacion'])) {
                $q .= " AND a.tipo_operacion = :tipo";
                $p[':tipo'] = $filtros['tipo_operacion'];
            }
            if (!empty($filtros['id_usuario'])) {
                $q .= " AND a.usuario_modificacion = :u";
                $p[':u'] = (int)$filtros['id_usuario'];
            }
            if (!empty($filtros['busqueda'])) {
                $q .= " AND (n.nombre LIKE :b1 OR n.codigo LIKE :b2 OR u.nombre LIKE :b3 OR a.campo_modificado LIKE :b4)";
                $b = '%' . $filtros['busqueda'] . '%';
                $p[':b1'] = $b;
                $p[':b2'] = $b;
                $p[':b3'] = $b;
                $p[':b4'] = $b;
            }
            if (!empty($filtros['fecha_desde'])) {
                $q .= " AND DATE(a.fecha_modificacion) >= :desde";
                $p[':desde'] = $filtros['fecha_desde'];
            }
            if (!empty($filtros['fecha_hasta'])) {
                $q .= " AND DATE(a.fecha_modificacion) <= :hasta";
                $p[':hasta'] = $filtros['fecha_hasta'];
            }
            $q .= " ORDER BY a.fecha_modificacion DESC, a.id_auditoria DESC";
            if (!empty($filtros['limit'])) {
                $q .= " LIMIT :limit";
                $p[':limit'] = (int)$filtros['limit'];
                if (isset($filtros['offset'])) {
                    $q .= " OFFSET :offset";
                    $p[':offset'] = (int)$filtros['offset'];
                }
            }
            $s = $this->conn->prepare($q);
            foreach ($p as $k => $v) {
                $s->bindValue($k, $v, in_array($k, [':limit', ':offset', ':nid', ':u'], true) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $s->execute();
            $res = $s->fetchAll();
            return is_array($res) ? $res : [];
        } catch (Exception $e) {
            error_log("NuevoActivo::obtenerAuditoria: " . $e->getMessage());
            return [];
        }
    }

    public function contarAuditoria($filtros = []) {
        try {
            $q = "SELECT COUNT(*) AS total FROM nuevos_activos_auditoria a
                  LEFT JOIN usuarios u ON u.id_usuario = a.usuario_modificacion
                  LEFT JOIN nuevos_activos n ON n.id_nuevo_activo = a.id_nuevo_activo
                  WHERE 1=1";
            $p = [];
            if (!empty($filtros['tipo_operacion'])) {
                $q .= " AND a.tipo_operacion = :tipo";
                $p[':tipo'] = $filtros['tipo_operacion'];
            }
            if (!empty($filtros['id_usuario'])) {
                $q .= " AND a.usuario_modificacion = :u";
                $p[':u'] = (int)$filtros['id_usuario'];
            }
            if (!empty($filtros['busqueda'])) {
                $q .= " AND (n.nombre LIKE :b1 OR n.codigo LIKE :b2 OR u.nombre LIKE :b3)";
                $b = '%' . $filtros['busqueda'] . '%';
                $p[':b1'] = $b;
                $p[':b2'] = $b;
                $p[':b3'] = $b;
            }
            $s = $this->conn->prepare($q);
            foreach ($p as $k => $v) $s->bindValue($k, $v);
            $s->execute();
            return (int)($s->fetch()['total'] ?? 0);
        } catch (Exception $e) {
            return 0;
        }
    }

    // Reporte general para el panel: conteos por categoría, estado y sede
    public function reporteGeneral() {
        try {
            $porCategoria = $this->conn->query(
                "SELECT c.id_categoria, c.nombre, c.clave, c.icono, c.color, COUNT(n.id_nuevo_activo) AS total
                 FROM categorias_inventario c
                 LEFT JOIN nuevos_activos n ON n.id_categoria = c.id_categoria AND n.activo = 1
                 WHERE c.activo = 1 GROUP BY c.id_categoria ORDER BY total DESC, c.nombre ASC"
            )->fetchAll();
            $porEstado = $this->conn->query(
                "SELECT estado, COUNT(*) AS total FROM nuevos_activos WHERE activo = 1 GROUP BY estado"
            )->fetchAll();
            $porSede = $this->conn->query(
                "SELECT COALESCE(NULLIF(sede,''),'(Sin sede)') AS sede, COUNT(*) AS total
                 FROM nuevos_activos WHERE activo = 1 GROUP BY sede ORDER BY total DESC LIMIT 10"
            )->fetchAll();
            $total = (int)$this->conn->query("SELECT COUNT(*) AS t FROM nuevos_activos WHERE activo = 1")->fetch()['t'];
            return [
                'total' => $total,
                'porCategoria' => is_array($porCategoria) ? $porCategoria : [],
                'porEstado' => is_array($porEstado) ? $porEstado : [],
                'porSede' => is_array($porSede) ? $porSede : [],
                'porDireccion' => $this->reportePorDireccion(),
            ];
        } catch (Exception $e) {
            error_log("NuevoActivo::reporteGeneral: " . $e->getMessage());
            return ['total' => 0, 'porCategoria' => [], 'porEstado' => [], 'porSede' => [], 'porDireccion' => []];
        }
    }

    /** Conteo de activos por Dirección (responsable asignado) */
    public function reportePorDireccion() {
        try {
            $q = "SELECT COALESCE(NULLIF(t.direccion, ''), '(Sin asignar)') AS direccion, COUNT(*) AS total
                  FROM nuevos_activos n
                  LEFT JOIN trabajadores_responsables t ON t.id_trabajador = n.id_trabajador AND t.activo = 1
                  WHERE n.activo = 1
                  GROUP BY COALESCE(NULLIF(t.direccion, ''), '(Sin asignar)')
                  ORDER BY total DESC, direccion ASC";
            $res = $this->conn->query($q)->fetchAll();
            $out = [];
            foreach ($res as $r) {
                $out[] = ['direccion' => $r['direccion'], 'total' => (int)$r['total']];
            }
            return $out;
        } catch (Exception $e) {
            error_log("NuevoActivo::reportePorDireccion: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Abreviatura de la sede según el catálogo de códigos de inventario.
     * Ej.: "Sede Tunja" => "TJ", "Sede Sogamoso" => "SO", "Sede Parqueadero" => "COL".
     */
    public function abrevSede($sede) {
        $map = [
            'Tunja' => 'TJ', 'Sede Tunja' => 'TJ', 'principal Tunja' => 'TJ', 'Sede principal Tunja' => 'TJ', 'San Rafael Tunja' => 'TJ',
            'Parque Memorial Jardines de Santa Isabel' => 'PSI', 'PMJSI' => 'PSI', 'Parque Memorial Santa Isabel' => 'PSI', 'Parque Memorial Jardines' => 'PSI',
            'Sede Chiquinquirá' => 'CH', 'Chiquinquirá' => 'CH', 'Chiquinquira' => 'CH', 'Sede Quindío' => 'CH',
            'Sede Villa de Leyva' => 'VL', 'Villa de Leyva' => 'VL',
            'Sede Moniquirá' => 'MQ', 'Moniquirá' => 'MQ', 'Moniquira' => 'MQ',
            'Sede Sogamoso' => 'SO', 'Sogamoso' => 'SO',
            'Sede Santa Sofía' => 'SS', 'Santa Sofía' => 'SS', 'Santa Sofia' => 'SS',
            'Sede Barbosa' => 'BB', 'Barbosa' => 'BB',
            'Sede Parqueadero' => 'COL', 'Parqueadero' => 'COL',
            'Sede Duitama' => 'DU', 'Duitama' => 'DU',
        ];
        $key = trim((string)$sede);
        if ($key !== '') {
            $k = preg_replace('/^Sede\s+/i', '', $key);
            if (isset($map[$k])) return $map[$k];
            if (isset($map[$key])) return $map[$key];
        }
        $palabras = preg_split('/[\s\-_]+/', trim((string)$key));
        $ini = '';
        foreach ($palabras as $p) {
            if ($p === '') continue;
            $ini .= strtoupper(substr($p, 0, 1));
        }
        return $ini === '' ? 'GEN' : strtoupper($ini);
    }

    /**
     * Número de área a partir del nombre del área (catálogo de códigos de inventario).
     */
    public function numeroAreaDesdeNombre($areaNombre) {
        $norm = function ($v) {
            $s = strtolower(trim((string)$v));
            $s = str_replace(['á', 'é', 'í', 'ó', 'ú', 'ñ'], ['a', 'e', 'i', 'o', 'u', 'n'], $s);
            return preg_replace('/[^a-z0-9]/', '', $s);
        };
        $map = [
            // Áreas de la Sede Tunja
            'direccionadministrativa' => '01',
            'direcciondeoperaciones' => '02',
            'operaciones' => '02',
            'direccionfinanciera' => '03',
            'financiera' => '03',
            'juridica' => '04',
            'oficinagerencial' => '05',
            'desarrollocorporativo' => '06',
            'contabilidad' => '07',
            'coordinacion' => '08',
            'compras' => '09',
            'laboratorio' => '10',
            'tesoreria' => '11',
            'recaudoycartera' => '12',
            'talentohumano' => '13',
            'sistemas' => '14',
            'comercialprevisionyparque' => '15',
            'experiencia' => '16',
            'cctv' => '17',
            'almacen' => '18',
            'mercadeo' => '19',
            'caja' => '20',
            // Oficinas administrativas y áreas comunes
            'oficinaadministrativa' => '02',
            'gerencia' => '05',
            'coordinaciondeservicios' => '08',
        ];
        $k = $norm($areaNombre);
        if ($k !== '' && isset($map[$k])) return $map[$k];
        return '00';
    }

    /**
     * Genera el código fijo del activo con el formato de inventario:
     * {ABREVIATURA_SEDE}-{NUMERO_AREA}-{ID}   (activos / enseres no vehiculares)
     * {ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA} (vehículos)
     * Ej.: SO-02-147  o  COL-04-BME178
     */
    public function generarCodigoFijo($idNuevoActivo = null) {
        $id = $idNuevoActivo !== null ? (int)$idNuevoActivo : (int)($this->id_nuevo_activo ?? 0);
        $sede = '';
        $placa = '';
        $esVehiculo = false;
        $areaNum = '00';
        if ($id > 0) {
            try {
                $s = $this->conn->prepare("SELECT n.*, c.nombre AS cat_nombre FROM {$this->table} n INNER JOIN categorias_inventario c ON c.id_categoria = n.id_categoria WHERE n.id_nuevo_activo = :id AND n.activo = 1 LIMIT 1");
                $s->bindValue(':id', $id, PDO::PARAM_INT);
                $s->execute();
                $row = $s->fetch();
                if ($row) {
                    $sede = trim((string)($row['sede'] ?? ''));
                    $placa = strtoupper(trim((string)($row['codigo_placa'] ?? '')));
                    $catNombre = (string)($row['cat_nombre'] ?? '');
                    $esVehiculo = (stripos($catNombre, 'flota') !== false || stripos($catNombre, 'transporte') !== false);
                    $areaNum = '00';
                    if (!empty($row['id_trabajador'])) {
                        $s2 = $this->conn->prepare("SELECT area, direccion FROM trabajadores_responsables WHERE id_trabajador = :id AND activo = 1 LIMIT 1");
                        $s2->bindValue(':id', (int)$row['id_trabajador'], PDO::PARAM_INT);
                        $s2->execute();
                        $r2 = $s2->fetch();
                        if ($r2) {
                            $areaNombre = trim((string)($r2['area'] ?? ''));
                            if ($sede === '') $sede = trim((string)($r2['direccion'] ?? ''));
                            if ($areaNombre !== '') $areaNum = $this->numeroAreaDesdeNombre($areaNombre);
                        }
                    }
                }
            } catch (Exception $e) {
                error_log("NuevoActivo::generarCodigoFijo: " . $e->getMessage());
            }
        }
        $abrev = $this->abrevSede($sede);
        if ($esVehiculo) {
            // Vehículos: se elimina el código ID y se usa la placa.
            // Formato: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{PLACA}  Ej.: COL-04-BME178
            $placaFinal = $placa !== '' ? $placa : strtoupper(trim((string)($this->codigo_placa ?? '')));
            $placaFinal = (string)preg_replace('/[^A-Z0-9]/', '', (string)$placaFinal);
            if ($placaFinal === '') $placaFinal = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)($this->codigo ?? '')));
            if ($placaFinal === '') $placaFinal = '0';
            return strtoupper($abrev) . '-' . $areaNum . '-' . $placaFinal;
        }
        // Activos / enseres: {ABREVIATURA_SEDE}-{NUMERO_AREA}-{ID}
        // Ej.: SO-02-147
        return strtoupper($abrev) . '-' . $areaNum . '-' . (string)$id;
    }

        /**
     * Genera la imagen PNG (código de barras Code 128 + número) para el sticker del activo.
     * Devuelve el contenido binario de la imagen en formato PNG.
     * Dibujado localmente con GD, sin librerías externas.
     */
    public function generarImagenCodigoBarras($codigo, $ancho = 300, $alto = 120) {
        // Para el código de barras se eliminan los guiones (menos barras); el guion solo se usa en el texto mostrado
        $texto = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)$codigo));
        if ($texto === '') $texto = '0';

        // Tabla Code 128: 0-102 = valores, 103-105 = Start A/B/C, 106 = Stop
        static $P = [
            '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
            '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
            '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
            '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
            '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
            '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
            '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
            '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
            '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
            '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
            '114131','311141','411131','211412','211214','211232','2331112'
        ];

        // Subset B: valor = ASCII - 32
        $valores = [104]; // Start B
        $suma = 104;
        $i = 1;
        foreach (str_split($texto) as $ch) {
            $v = ord($ch) - 32;
            $valores[] = $v;
            $suma += $v * $i;

            $i++;
        }
        $valores[] = $suma % 103; // dígito de control
        $valores[] = 106;         // Stop

        $patron = '';
        foreach ($valores as $v) $patron .= $P[$v];
        $totalModulos = array_sum(array_map('intval', str_split($patron)));

        $quiet = 6.3; // zona de respeto en módulos
        $mod = 1.6;    // píxeles por módulo (barras más cortas / menos espacio ocupado)
        $anchoImg = max((int)$ancho, ($totalModulos + 2 * $quiet) * $mod);
        $altoImg  = max(60, (int)$alto);

        $img = imagecreatetruecolor($anchoImg, $altoImg);
        $fondo = imagecolorallocate($img, 255, 255, 255);
        imagefill($img, 0, 0, $fondo);
        $negro = imagecolorallocate($img, 0, 0, 0);

        $altoBarras = max(40, (int)($altoImg * 0.55));
        $yBarras = max(8, (int)(($altoImg - $altoBarras) / 2) - 8);

        $x = (int)(($anchoImg - $totalModulos * $mod) / 2);
        $esBarra = true;
        foreach (str_split($patron) as $w) {
            $px = (int)$w * $mod;
            if ($esBarra) {
                imagefilledrectangle($img, $x, $yBarras, $x + $px - 1, $yBarras + $altoBarras, $negro);
            }
            $x += $px;
            $esBarra = !$esBarra;
        }


        // Número debajo de las barras
        $font = 5;
        $wTxt = strlen($texto) * imagefontwidth($font);
        $xTxt = (int)(($anchoImg - $wTxt) / 2);
        $yTxt = $altoImg - imagefontheight($font) - 6;
        imagestring($img, $font, max(4, $xTxt), $yTxt, $texto, $negro);

        ob_start();
        imagepng($img, null, 0);
        $data = ob_get_clean();
        imagedestroy($img);
        return $data;
    }

    public function existeCodigo($codigo, $excluirId = null) {
        try {
            $q = "SELECT COUNT(*) AS t FROM nuevos_activos WHERE codigo = :c";
            if ($excluirId) $q .= " AND id_nuevo_activo <> :ex";
            $s = $this->conn->prepare($q);
            $s->bindValue(':c', trim($codigo));
            if ($excluirId) $s->bindValue(':ex', (int)$excluirId, PDO::PARAM_INT);
            $s->execute();
            return ((int)$s->fetch()['t']) > 0;
        } catch (Exception $e) {
            return false;
        }
    }

    public function limpiarParaImportacion() {
        foreach (['id_categoria','id_trabajador','id_almacen','codigo','codigo_serial','codigo_placa','fecha_ingreso','codigo_cuenta_contable','codigo_grupo_activo_fijo','descripcion','valor','nombre','sede','estado'] as $p) {
            $this->$p = null;
        }
        $this->id_nuevo_activo = null;
        $this->estado = 'operativo';
    }

    // ---------- Adjuntos (imágenes y archivos) ----------

    public static function esImagen($nombreArchivo) {
        $ext = strtolower(pathinfo((string)$nombreArchivo, PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }

    public function obtenerAdjuntos($idNuevoActivo) {
        try {
            $q = "SELECT a.*, u.nombre AS usuario_nombre
                  FROM nuevos_activos_adjuntos a
                  LEFT JOIN usuarios u ON u.id_usuario = a.usuario_subida
                  WHERE a.id_nuevo_activo = :id
                  ORDER BY a.fecha_subida DESC";
            $s = $this->conn->prepare($q);
            $s->bindValue(':id', (int)$idNuevoActivo, PDO::PARAM_INT);
            $s->execute();
            $res = $s->fetchAll();
            return is_array($res) ? $res : [];
        } catch (Exception $e) {
            // Tabla aún no creada: devolver vacío en lugar de romper la ficha
            error_log("NuevoActivo::obtenerAdjuntos: " . $e->getMessage());
            return [];
        }
    }

    public function contarAdjuntosPorActivos(array $ids) {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (empty($ids)) return [];
        try {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $s = $this->conn->prepare(
                "SELECT id_nuevo_activo, COUNT(*) AS total FROM nuevos_activos_adjuntos WHERE id_nuevo_activo IN ($ph) GROUP BY id_nuevo_activo"
            );
            foreach ($ids as $i => $v) {
                $s->bindValue($i + 1, $v, PDO::PARAM_INT);
            }
            $s->execute();
            $out = [];
            foreach ($s->fetchAll() as $row) {
                $out[(int)$row['id_nuevo_activo']] = (int)$row['total'];
            }
            return $out;
        } catch (Exception $e) {
            return [];
        }
    }

    public function agregarAdjunto($idNuevoActivo, $nombreOriginal, $rutaRelativa, $tipo, $tamano, $usuarioId, $descripcion = null) {
        $q = "INSERT INTO nuevos_activos_adjuntos
              (id_nuevo_activo, nombre_archivo, ruta_archivo, tipo_archivo, tamano_archivo, descripcion, usuario_subida)
              VALUES (:id, :nom, :ruta, :tipo, :tam, :desc, :u)";
        $s = $this->conn->prepare($q);
        $s->bindValue(':id', (int)$idNuevoActivo, PDO::PARAM_INT);
        $s->bindValue(':nom', $nombreOriginal);
        $s->bindValue(':ruta', $rutaRelativa);
        $s->bindValue(':tipo', $tipo ?: null);
        $s->bindValue(':tam', $tamano ? (int)$tamano : null, $tamano ? PDO::PARAM_INT : PDO::PARAM_STR);
        $s->bindValue(':desc', trim((string)($descripcion ?? '')) ?: null);
        $s->bindValue(':u', $usuarioId ?: null, $usuarioId ? PDO::PARAM_INT : PDO::PARAM_STR);
        $s->execute();
        return (int)$this->conn->lastInsertId();
    }

    public function obtenerAdjuntoPorId($idAdjunto) {
        $s = $this->conn->prepare("SELECT * FROM nuevos_activos_adjuntos WHERE id_adjunto = :id LIMIT 1");
        $s->bindValue(':id', (int)$idAdjunto, PDO::PARAM_INT);
        $s->execute();
        return $s->fetch();
    }

    public function eliminarAdjunto($idAdjunto) {
        $adj = $this->obtenerAdjuntoPorId($idAdjunto);
        if (!$adj) return null;
        $s = $this->conn->prepare("DELETE FROM nuevos_activos_adjuntos WHERE id_adjunto = :id");
        $s->bindValue(':id', (int)$idAdjunto, PDO::PARAM_INT);
        $s->execute();
        return $adj;
    }

    /** Deja rastro en auditoría cuando se sube o elimina un adjunto */
    public function auditarAdjunto($idNuevoActivo, $usuarioId, $accion, $nombreArchivo) {
        $prev = $this->usuario_creacion;
        $prevOrigen = $this->origen_auditoria;
        $this->usuario_creacion = $usuarioId;
        $this->origen_auditoria = 'web';
        if ($accion === 'eliminar') {
            $this->auditar('UPDATE', $idNuevoActivo, 'adjunto', $nombreArchivo, 'Adjunto eliminado');
        } else {
            $this->auditar('UPDATE', $idNuevoActivo, 'adjunto', null, 'Adjunto agregado: ' . $nombreArchivo);
        }
        $this->usuario_creacion = $prev;
        $this->origen_auditoria = $prevOrigen;
    }

    /**
     * Calcula la depreciación mensual usando el método lineal.
     * Fórmula: (valor - valor_residual) / (vida_util_anos * 12)
     */
    public function calcularDepreciacionMensual($idNuevoActivo = null) {
        $id = $idNuevoActivo !== null ? (int)$idNuevoActivo : (int)($this->id_nuevo_activo ?? 0);
        if ($id <= 0) return 0;
        try {
            $s = $this->conn->prepare("SELECT valor, valor_residual, vida_util_anos, fecha_adquisicion FROM {$this->table} WHERE id_nuevo_activo = :id AND activo = 1 LIMIT 1");
            $s->bindValue(':id', $id, PDO::PARAM_INT);
            $s->execute();
            $row = $s->fetch();
            if (!$row) return 0;
            $valor = (float)($row['valor'] ?? 0);
            $valorResidual = (float)($row['valor_residual'] ?? 0);
            $vidaUtil = (int)($row['vida_util_anos'] ?? 0);
            if ($vidaUtil <= 0) return 0;
            $meses = $vidaUtil * 12;
            $depreciable = $valor - $valorResidual;
            if ($depreciable <= 0) return 0;
            return round($depreciable / $meses, 2);
        } catch (Exception $e) {
            error_log("NuevoActivo::calcularDepreciacionMensual: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Genera el historial de depreciación mensual para un activo.
     * Crea registros desde la fecha de adquisición hasta el mes actual o fin de vida útil.
     */
    public function generarTablaDepreciacion($idNuevoActivo = null) {
        $id = $idNuevoActivo !== null ? (int)$idNuevoActivo : (int)($this->id_nuevo_activo ?? 0);
        if ($id <= 0) return false;
        try {
            $s = $this->conn->prepare("SELECT *, (valor - COALESCE(valor_residual, 0)) AS depreciable FROM {$this->table} WHERE id_nuevo_activo = :id AND activo = 1 LIMIT 1");
            $s->bindValue(':id', $id, PDO::PARAM_INT);
            $s->execute();
            $row = $s->fetch();
            if (!$row) return false;
            $fechaAdq = $row['fecha_adquisicion'] ? new DateTime($row['fecha_adquisicion']) : null;
            $vidaUtil = (int)($row['vida_util_anos'] ?? 0);
            $valor = (float)($row['valor'] ?? 0);
            $valorResidual = (float)($row['valor_residual'] ?? 0);
            $metodo = $row['metodo_depreciacion'] ?? 'lineal';
            if (!$fechaAdq || $vidaUtil <= 0 || $metodo !== 'lineal') return false;
            $mesesTotales = $vidaUtil * 12;
            $depreciable = $valor - $valorResidual;
            $depMensual = round($depreciable / $mesesTotales, 2);
            $acumulada = 0;
            $mesActual = clone $fechaAdq;
            $mesActual->setDate($mesActual->format('Y'), $mesActual->format('m'), 1);
            $hoy = new DateTime();
            $hoy->setDate($hoy->format('Y'), $hoy->format('m'), 1);
            $mesLimite = clone $fechaAdq;
            $mesLimite->modify("+{$mesesTotales} months");
            $mesFin = $mesActual < $hoy ? $mesActual : $hoy;
            if ($mesFin > $mesLimite) $mesFin = $mesLimite;
            // Eliminar registros existentes para recalcular
            $this->conn->prepare("DELETE FROM nuevos_activos_depreciacion WHERE id_nuevo_activo = :id")->execute([$id]);
            $insert = $this->conn->prepare("INSERT INTO nuevos_activos_depreciacion (id_nuevo_activo, mes, depreciacion_mensual, depreciacion_acumulada, valor_libro, fecha_calculo) VALUES (:id, :mes, :dm, :da, :vl, NOW())");
            $cont = 0;
            while ($mesActual <= $mesFin && $cont < $mesesTotales) {
                $acumulada = round(min($acumulada + $depMensual, $depreciable), 2);
                $vl = round(max($valor - $acumulada, $valorResidual), 2);
                $insert->execute([
                    ':id' => $id,
                    ':mes' => $mesActual->format('Y-m-01'),
                    ':dm' => $depMensual,
                    ':da' => $acumulada,
                    ':vl' => $vl,
                ]);
                $mesActual->modify('+1 month');
                $cont++;
            }
            // Actualizar totales en el activo
            $upd = $this->conn->prepare("UPDATE {$this->table} SET depreciacion_acumulada = :da, valor_libro = :vl WHERE id_nuevo_activo = :id");
            $upd->execute([
                ':da' => round(min($acumulada, $depreciable), 2),
                ':vl' => round(max($valor - min($acumulada, $depreciable), $valorResidual), 2),
                ':id' => $id,
            ]);
            return true;
        } catch (Exception $e) {
            error_log("NuevoActivo::generarTablaDepreciacion: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtiene el historial de depreciación de un activo ordenado por mes.
     */
    public function obtenerHistorialDepreciacion($idNuevoActivo) {
        try {
            $s = $this->conn->prepare("SELECT * FROM nuevos_activos_depreciacion WHERE id_nuevo_activo = :id ORDER BY mes ASC");
            $s->bindValue(':id', (int)$idNuevoActivo, PDO::PARAM_INT);
            $s->execute();
            return $s->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log("NuevoActivo::obtenerHistorialDepreciacion: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Exporta la auditoría de un activo a formato CSV.
     * Devuelve el contenido CSV como string.
     */
    public function exportarAuditoriaCSV($idNuevoActivo) {
        try {
            $s = $this->conn->prepare("SELECT a.*, u.nombre AS usuario_nombre, u.email AS usuario_email FROM nuevos_activos_auditoria a LEFT JOIN usuarios u ON u.id_usuario = a.usuario_modificacion WHERE a.id_nuevo_activo = :id ORDER BY a.fecha_creacion ASC");
            $s->bindValue(':id', (int)$idNuevoActivo, PDO::PARAM_INT);
            $s->execute();
            $rows = $s->fetchAll() ?: [];
            $csv = "Fecha,Usuario,Email,Tipo,Campo,Valor Anterior,Valor Nuevo,Descripción,Origen\n";
            foreach ($rows as $r) {
                $csv .= sprintf(
                    "%s,%s,%s,%s,%s,%s,%s,%s,%s\n",
                    $r['fecha_creacion'] ?? '',
                    $r['usuario_nombre'] ?? '',
                    $r['usuario_email'] ?? '',
                    $r['tipo_operacion'] ?? '',
                    $r['campo_modificado'] ?? '',
                    '"' . str_replace('"', '""', $r['valor_anterior'] ?? '') . '"',
                    '"' . str_replace('"', '""', $r['valor_nuevo'] ?? '') . '"',
                    '"' . str_replace('"', '""', $r['descripcion'] ?? '') . '"',
                    $r['origen'] ?? ''
                );
            }
            return $csv;
        } catch (Exception $e) {
            error_log("NuevoActivo::exportarAuditoriaCSV: " . $e->getMessage());
            return '';
        }
    }

    /** Lista direcciones distintas (para filtros/informes) */
    public function listarDirecciones() {
        try {
            if (!$this->tablaTrabajadoresExiste()) return [];
            $s = $this->conn->query("SELECT DISTINCT direccion FROM trabajadores_responsables WHERE direccion IS NOT NULL AND direccion <> '' ORDER BY direccion");
            return $s ? ($s->fetchAll(PDO::FETCH_COLUMN) ?: []) : [];
        } catch (Exception $e) {
            error_log("NuevoActivo::listarDirecciones: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtiene indicadores por dirección para informes gerenciales.
     */
    public function obtenerIndicadoresDireccion($direccion = null, $mes = null, $anio = null, $desde = null, $hasta = null) {
        try {
            $conTrab = $this->tablaTrabajadoresExiste();
            $joinTrab = $conTrab ? " LEFT JOIN trabajadores_responsables t ON t.id_trabajador = n.id_trabajador" : "";
            $where = "WHERE n.activo = 1";
            $params = [];
            if ($direccion && $conTrab) {
                $where .= " AND t.direccion = :dir";
                $params[':dir'] = $direccion;
            }
            $tieneRango = (!empty($desde) || !empty($hasta));
            if ($tieneRango) {
                if (!empty($desde)) {
                    $where .= " AND DATE(n.fecha_creacion) >= :desde";
                    $params[':desde'] = $desde;
                }
                if (!empty($hasta)) {
                    $where .= " AND DATE(n.fecha_creacion) <= :hasta";
                    $params[':hasta'] = $hasta;
                }
            } elseif ($mes && $anio) {
                $where .= " AND MONTH(n.fecha_creacion) = :mes AND YEAR(n.fecha_creacion) = :anio";
                $params[':mes'] = (int)$mes;
                $params[':anio'] = (int)$anio;
            }
            $q = "SELECT n.estado, COUNT(*) as total, SUM(COALESCE(n.valor, 0)) as valor_total,
                         SUM(COALESCE(n.depreciacion_acumulada, 0)) as dep_acumulada,
                         SUM(COALESCE(n.valor_libro, 0)) as valor_libro_total
                  FROM {$this->table} n $joinTrab $where
                  GROUP BY n.estado";
            $s = $this->conn->prepare($q);
            foreach ($params as $k => $v) $s->bindValue($k, $v);
            $s->execute();
            $porEstado = $s->fetchAll() ?: [];
            // Totales generales
            $q2 = "SELECT COUNT(*) as total_activos, SUM(COALESCE(n.valor, 0)) as valor_total,
                          SUM(COALESCE(n.depreciacion_acumulada, 0)) as dep_total,
                          SUM(COALESCE(n.valor_libro, 0)) as vl_total
                   FROM {$this->table} n $joinTrab $where";
            $s2 = $this->conn->prepare($q2);
            foreach ($params as $k => $v) $s2->bindValue($k, $v);
            $s2->execute();
            $totales = $s2->fetch() ?: [];
            return ['porEstado' => $porEstado, 'totales' => $totales];
        } catch (Exception $e) {
            error_log("NuevoActivo::obtenerIndicadoresDireccion: " . $e->getMessage());
            return ['porEstado' => [], 'totales' => []];
        }
    }
}
