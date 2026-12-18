<?php
$page_title = 'Listado de Activos';
require_once __DIR__ . '/../layout/header.php';

$esDireccion = !empty($direccionFiltro);
$qBase = function ($over = []) {
    $p = ['action' => 'nuevos_activos', 'subaction' => 'listado'];
    if ($esDireccion) {
        $p['direccion'] = $direccionFiltro;
    }
    return BASE_URL . 'index.php?' . http_build_query(array_merge($p, $over));
};

$estadoColores = [
    'operativo' => '#10b981',
    'en_reparacion' => '#f59e0b',
    'fuera_servicio' => '#ef4444',
    'en_baja' => '#6b7280',
    'almacen' => '#8b5cf6',
];
?>

<style>
.tabla-activos { width: 100%; border-collapse: separate; border-spacing: 0; font-size: .88rem; }
.tabla-activos thead th { background: #1e293b; color: #fff; text-align: left; padding: .7rem .8rem; font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; white-space: nowrap; }
.tabla-activos thead th:first-child { border-top-left-radius: 10px; }
.tabla-activos thead th:last-child { border-top-right-radius: 10px; }
.tabla-activos tbody td { padding: .7rem .8rem; border-bottom: 1px solid #eef2f7; vertical-align: middle; }
.tabla-activos tbody tr { transition: background .12s; }
.tabla-activos tbody tr:hover { background: #f0f7ff; }
.tabla-activos tbody tr:last-child td { border-bottom: none; }
.codigo-chip { display: inline-block; font-family: Consolas, monospace; font-weight: 700; background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe; border-radius: 6px; padding: .15rem .5rem; font-size: .8rem; }
.activo-nombre { font-weight: 600; color: #0f172a; }
.activo-sub { display: block; font-size: .75rem; color: #64748b; font-weight: 400; }
.estado-pill { display: inline-flex; align-items: center; gap: .4rem; font-size: .78rem; font-weight: 600; background: #f1f5f9; border-radius: 999px; padding: .25rem .7rem; white-space: nowrap; }
.estado-dot { width: 9px; height: 9px; border-radius: 50%; flex-shrink: 0; }
.valor-destacado { font-weight: 700; color: #047857; white-space: nowrap; }
.adj-badge { display: inline-flex; align-items: center; gap: .3rem; background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: .78rem; border-radius: 999px; padding: .25rem .65rem; text-decoration: none; }
.adj-badge:hover { background: #bae6fd; }
.action-buttons { display: flex; gap: .35rem; }
.btn-icon { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; background: #f1f5f9; color: #334155; text-decoration: none; transition: all .15s; }
.btn-icon:hover { background: #2563eb; color: #fff; transform: translateY(-1px); }
.btn-icon.btn-danger:hover { background: #dc2626; }
.filters-form .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; }
.filters-form .form-actions { margin-top: 1rem; display: flex; gap: .5rem; }
.pagination-wrapper { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: .75rem; margin-top: 1rem; padding: .75rem 1rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; }
.pagination-info { color: #64748b; font-size: .85rem; }
.pagination { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.pagination-link { min-width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0 10px; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; color: #334155; text-decoration: none; font-size: .85rem; font-weight: 500; transition: all .15s; }
a.pagination-link:hover { background: #eff6ff; border-color: #2563eb; color: #1d4ed8; transform: translateY(-1px); box-shadow: 0 2px 6px rgba(37,99,235,.15); }
.pagination-link.active { background: #2563eb; border-color: #2563eb; color: #fff; font-weight: 700; box-shadow: 0 2px 8px rgba(37,99,235,.35); }
.pagination-link.pagination-nav { font-weight: 600; }
.pagination-ellipsis { color: #94a3b8; padding: 0 2px; }
@media (max-width: 640px) {
    .tabla-activos thead { display: none; }
    .tabla-activos, .tabla-activos tbody, .tabla-activos tr, .tabla-activos td { display: block; width: 100%; }
    .tabla-activos tbody tr { border: 1px solid #e2e8f0; border-radius: 10px; margin-bottom: .75rem; padding: .25rem .5rem; }
    .tabla-activos tbody td { border: none; padding: .3rem .5rem; }
}
</style>

<div class="page-header">
    <h1><i class="fas fa-list-alt"></i> Listado de Activos<?php echo $esDireccion ? ' por Dirección' : ''; ?></h1>
    <div class="header-actions">
        <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Panel</a>
        <?php if ($puedeGenerarFormato): ?>
            <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=formato" class="btn btn-success"><i class="fas fa-file-pdf"></i> Formato Inventario</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($esDireccion): ?>
<?php
    $mesSel = (int)($_GET['mes'] ?? 0);
    $anioSel = (int)($_GET['anio'] ?? 0);
    $desdeSel = trim($_GET['desde'] ?? '');
    $hastaSel = trim($_GET['hasta'] ?? '');
    if ($desdeSel === '' && $hastaSel === '' && $mesSel <= 0 && $anioSel <= 0) { $mesSel = (int)date('n'); $anioSel = (int)date('Y'); }
    $mesesN = ['', 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
    $exportBase = BASE_URL . 'index.php?action=nuevos_activos&subaction=informe_direccion&direccion=' . urlencode($direccionFiltro) . '&mes=' . $mesSel . '&anio=' . $anioSel . '&desde=' . urlencode($desdeSel) . '&hasta=' . urlencode($hastaSel);
    $periodoTxt = ($desdeSel || $hastaSel) ? (($desdeSel ?: '...') . ' a ' . ($hastaSel ?: '...')) : (($mesesN[$mesSel] ?? '') . ' ' . $anioSel);
?>
<div class="card">
    <div class="card-body" style="padding: 1rem 1.25rem;">
        <div style="display:flex; align-items:center; gap:.75rem; flex-wrap:wrap; justify-content:space-between;">
            <div style="display:flex; align-items:center; gap:.75rem; flex-wrap:wrap;">
                <span class="estado-pill" style="background:#e0f2fe; color:#075985;">
                    <span class="estado-dot" style="background:#0284c7;"></span>
                    Dirección: <?php echo htmlspecialchars($direccionFiltro); ?>
                </span>
                <span class="valor-destacado"><?php echo number_format($total); ?> activo(s) asignado(s)</span>
            </div>
            <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                <a href="<?php echo $exportBase; ?>&exportar=1&formato=xls" class="btn btn-success btn-sm"><i class="fas fa-file-excel"></i> Exportar Excel (.xls)</a>
                <a href="<?php echo $exportBase; ?>&exportar=1&formato=pdf" target="_blank" class="btn btn-danger btn-sm"><i class="fas fa-file-pdf"></i> Exportar PDF</a>
                <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=listado" class="btn btn-secondary btn-sm"><i class="fas fa-undo"></i> Ver todas</a>
            </div>
        </div>
        <form method="GET" action="<?php echo BASE_URL; ?>index.php" style="margin-top:.9rem; display:flex; gap:.75rem; align-items:flex-end; flex-wrap:wrap;">
            <input type="hidden" name="action" value="nuevos_activos">
            <input type="hidden" name="subaction" value="listado">
            <input type="hidden" name="direccion" value="<?php echo htmlspecialchars($direccionFiltro); ?>">
            <div class="form-group" style="margin:0;">
                <label style="font-size:.8rem;">Mes (informe)</label>
                <select name="mes">
                    <option value="">(Usar rango)</option>
                    <?php for ($m=1; $m<=12; $m++): ?>
                        <option value="<?php echo $m; ?>" <?php echo ($mesSel===$m && $desdeSel==='' && $hastaSel==='')?'selected':''; ?>><?php echo $mesesN[$m]; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label style="font-size:.8rem;">Año</label>
                <input type="number" name="anio" value="<?php echo $anioSel ?: date('Y'); ?>" min="2020" max="2035" style="width:100px;">
            </div>
            <div class="form-group" style="margin:0;">
                <label style="font-size:.8rem;">Desde</label>
                <input type="date" name="desde" value="<?php echo htmlspecialchars($desdeSel); ?>">
            </div>
            <div class="form-group" style="margin:0;">
                <label style="font-size:.8rem;">Hasta</label>
                <input type="date" name="hasta" value="<?php echo htmlspecialchars($hastaSel); ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-sync"></i> Actualizar informe</button>
        </form>
        <small style="display:block; margin-top:.5rem; color:#64748b;">Periodo del informe: <?php echo htmlspecialchars($periodoTxt); ?>. Si diligencias rango de fechas, este tiene prioridad sobre mes/año.</small>
    </div>
</div>

<?php if (!empty($indicadoresDireccion)): ?>
<div class="card">
    <div class="card-header"><h3><i class="fas fa-chart-pie"></i> Informe mensual - <?php echo htmlspecialchars($direccionFiltro); ?> (<?php echo $mesesN[$mesSel] . ' ' . $anioSel; ?>)</h3></div>
    <div class="card-body">
        <div class="stats-grid" style="margin-bottom:1rem;">
            <div class="stat-card stat-info"><div class="stat-content"><h3><?php echo number_format((int)($indicadoresDireccion['totales']['total_activos'] ?? 0)); ?></h3><p>Total activos</p></div></div>
            <div class="stat-card stat-success"><div class="stat-content"><h3>$<?php echo number_format((float)($indicadoresDireccion['totales']['valor_total'] ?? 0), 0, ',', '.'); ?></h3><p>Valor total</p></div></div>
            <div class="stat-card stat-warning"><div class="stat-content"><h3>$<?php echo number_format((float)($indicadoresDireccion['totales']['dep_total'] ?? 0), 0, ',', '.'); ?></h3><p>Depreciación acum.</p></div></div>
            <div class="stat-card stat-primary"><div class="stat-content"><h3>$<?php echo number_format((float)($indicadoresDireccion['totales']['valor_libro_total'] ?? $indicadoresDireccion['totales']['vl_total'] ?? 0), 0, ',', '.'); ?></h3><p>Valor en libros</p></div></div>
        </div>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1rem; margin-bottom:1rem;">
            <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:1rem;"><canvas id="chartDirEstado"></canvas></div>
            <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:1rem;"><canvas id="chartDirValor"></canvas></div>
            <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:1rem;"><canvas id="chartDirDep"></canvas></div>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Estado</th><th>Cantidad</th><th>Valor Total</th><th>Dep. Acumulada</th><th>Valor en Libros</th></tr></thead>
                <tbody>
                    <?php foreach ($indicadoresDireccion['porEstado'] ?? [] as $row): 
                        $estadoNom = $estados[$row['estado']] ?? $row['estado']; ?>
                    <tr>
                        <td><?php echo htmlspecialchars($estadoNom); ?></td>
                        <td><?php echo number_format((int)$row['total']); ?></td>
                        <td>$<?php echo number_format((float)($row['valor_total'] ?? 0), 0, ',', '.'); ?></td>
                        <td>$<?php echo number_format((float)($row['dep_acumulada'] ?? 0), 0, ',', '.'); ?></td>
                        <td>$<?php echo number_format((float)($row['valor_libro_total'] ?? 0), 0, ',', '.'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($indicadoresDireccion['porEstado'])): ?>
                    <tr><td colspan="5" class="text-center">Sin datos para el periodo seleccionado.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function(){
    const porEstado = <?php echo json_encode(array_values($indicadoresDireccion['porEstado'] ?? [])); ?>;
    const labels = porEstado.map(r => {
        const m = <?php echo json_encode($estados); ?>;
        return m[r.estado] || r.estado || 'Sin estado';
    });
    const colores = ['#10b981','#f59e0b','#ef4444','#6b7280','#3b82f6','#8b5cf6','#ec4899','#14b8a6'];
    const mk = (id, type, label, data, color) => {
        const el = document.getElementById(id); if(!el) return;
        new Chart(el, { type, data: { labels, datasets: [{ label, data, backgroundColor: type==='doughnut'?colores:color, borderWidth: 1 }] },
            options: { responsive:true, plugins:{ legend:{ display: type==='doughnut', position:'bottom' }, title:{ display:true, text:label } }, scales: type==='doughnut'?{}:{ y:{ beginAtZero:true } } } });
    };
    mk('chartDirEstado','doughnut','Activos por estado', porEstado.map(r=>+r.total), '#3b82f6');
    mk('chartDirValor','bar','Valor total por estado', porEstado.map(r=>+(r.valor_total||0)), '#10b981');
    mk('chartDirDep','bar','Depreciación acumulada por estado', porEstado.map(r=>+(r.dep_acumulada||0)), '#ef4444');
})();
</script>
<?php endif; ?>
<?php endif; ?>

<?php
$genParams = ['action' => 'nuevos_activos', 'subaction' => 'formato', 'generar_listado' => '1'];
foreach (['id_categoria', 'estado', 'sede', 'busqueda', 'con_codigo', 'direccion'] as $k) {
    if (!empty($filtrosListado[$k])) $genParams[$k] = $filtrosListado[$k];
}
$genUrl = BASE_URL . 'index.php?' . http_build_query($genParams);
?>

<div class="card">
    <div class="card-header"><h3><i class="fas fa-filter"></i> Filtros</h3></div>
    <div class="card-body">
        <form method="GET" action="<?php echo BASE_URL; ?>index.php" class="filters-form">
            <input type="hidden" name="action" value="nuevos_activos">
            <input type="hidden" name="subaction" value="listado">
            <?php if ($esDireccion): ?>
                <input type="hidden" name="direccion" value="<?php echo htmlspecialchars($direccionFiltro); ?>">
            <?php endif; ?>
            <div class="form-grid">
                <div class="form-group">
                    <label>Búsqueda (código, serial, nombre, responsable)</label>
                    <input type="text" name="busqueda" value="<?php echo htmlspecialchars($filtrosListado['busqueda'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Estado</label>
                    <select name="estado">
                        <option value="">Todos</option>
                        <?php foreach ($estados as $k => $v): ?>
                            <option value="<?php echo $k; ?>" <?php echo ((($filtrosListado['estado'] ?? '') === $k)) ? 'selected' : ''; ?>><?php echo $v; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Sede</label>
                    <input type="text" name="sede" value="<?php echo htmlspecialchars($filtrosListado['sede'] ?? ''); ?>" placeholder="Filtrar por sede">
                </div>
                <div class="form-group">
                    <label>Código del activo</label>
                    <select name="con_codigo">
                        <option value="">Todos</option>
                        <option value="con" <?php echo (($filtrosListado['con_codigo'] ?? '') === 'con') ? 'selected' : ''; ?>>Con código</option>
                        <option value="sin" <?php echo (($filtrosListado['con_codigo'] ?? '') === 'sin') ? 'selected' : ''; ?>>Sin código (incluye serial/placa)</option>
                        <option value="sin_serial" <?php echo (($filtrosListado['con_codigo'] ?? '') === 'sin_serial') ? 'selected' : ''; ?>>Sin código serial</option>
                        <option value="sin_placa" <?php echo (($filtrosListado['con_codigo'] ?? '') === 'sin_placa') ? 'selected' : ''; ?>>Sin código de placa</option>
                    </select>
                </div>
            </div>
            <div class="form-actions">
                <a href="<?php echo $genUrl; ?>" class="btn btn-success"><i class="fas fa-file-pdf"></i> Generar formato (activos filtrados)</a>
                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filtrar</button>
                <a href="<?php echo $esDireccion ? $qBase([]) : BASE_URL . 'index.php?action=nuevos_activos&subaction=listado'; ?>" class="btn btn-secondary"><i class="fas fa-redo"></i> Limpiar</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3><i class="fas fa-table"></i> Listado de Activos</h3></div>
    <div class="card-body">
        <?php if (empty($activos)): ?>
            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <p>No hay activos con los filtros actuales</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="tabla-activos">
                    <thead>
                        <tr>
                            <th>Activo</th>
                            <th>Sede</th>
                            <th>Estado</th>
                            <th>Trabajador</th>
                            <th>Valor</th>
                            <th style="text-align:center;">Adjuntos</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activos as $a): ?>
                            <?php $colorEst = $estadoColores[$a['estado']] ?? '#64748b'; ?>
                            <tr>
                                <td>
                                    <span class="codigo-chip"><?php echo htmlspecialchars($a['codigo']); ?></span>
                                    <span class="activo-nombre"><?php echo htmlspecialchars($a['nombre']); ?></span>
                                    <span class="activo-sub">Serial: <?php echo htmlspecialchars($a['codigo_serial'] ?: '—'); ?><?php echo !empty($a['codigo_placa']) ? ' · Placa: ' . htmlspecialchars($a['codigo_placa']) : ''; ?></span>
                                </td>
                                <td><i class="fas fa-map-marker-alt" style="color:#94a3b8;"></i> <?php echo htmlspecialchars($a['sede'] ?: '—'); ?></td>
                                <td><span class="estado-pill"><span class="estado-dot" style="background:<?php echo $colorEst; ?>;"></span><?php echo $estados[$a['estado']] ?? $a['estado']; ?></span></td>
                                <td><?php echo htmlspecialchars($a['trabajador_nombre'] ?? '' ?: '—'); ?></td>
                                <td class="valor-destacado"><?php echo isset($a['valor']) && $a['valor'] !== null && $a['valor'] !== '' ? '$' . number_format((float)$a['valor'], 0, ',', '.') : '—'; ?></td>
                                <td style="text-align:center;">
                                    <?php $nAdj = (int)(($conteoAdjuntos ?? [])[(int)$a['id_nuevo_activo']] ?? 0); ?>
                                    <?php if ($nAdj > 0): ?>
                                        <a class="adj-badge" href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=ver&id=<?php echo (int)$a['id_nuevo_activo']; ?>" title="Ver adjuntos">
                                            <i class="fas fa-paperclip"></i> <?php echo $nAdj; ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons" style="justify-content:center;">
                                        <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=ver&id=<?php echo (int)$a['id_nuevo_activo']; ?>" class="btn-icon" title="Ver"><i class="fas fa-eye"></i></a>
                                        <?php if ($puedeGestionar): ?>
                                            <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=editar&id=<?php echo (int)$a['id_nuevo_activo']; ?>" class="btn-icon" title="Editar"><i class="fas fa-edit"></i></a>
                                            <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=eliminar&id=<?php echo (int)$a['id_nuevo_activo']; ?>" class="btn-icon btn-danger" title="Eliminar" onclick="return confirm('¿Eliminar este activo?')"><i class="fas fa-trash"></i></a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $desde = $total ? (($pagina - 1) * $porPagina + 1) : 0;
            $hasta = min($pagina * $porPagina, $total);
            $ventana = [];
            for ($p = 1; $p <= $totalPaginas; $p++) {
                if ($p === 1 || $p === $totalPaginas || abs($p - $pagina) <= 2) $ventana[] = $p;
            }
            ?>
            <div class="pagination-wrapper">
                <div class="pagination-info">Mostrando <?php echo number_format($desde); ?>–<?php echo number_format($hasta); ?> de <?php echo number_format($total); ?> registros · Página <?php echo $pagina; ?> de <?php echo $totalPaginas; ?></div>
                <?php if ($totalPaginas > 1): ?>
                    <nav class="pagination">
                        <?php if ($pagina > 1): ?>
                            <a class="pagination-link pagination-nav" href="<?php echo $qBase(['pagina' => 1]); ?>" title="Primera página"><i class="fas fa-angle-double-left"></i></a>
                            <a class="pagination-link pagination-nav" href="<?php echo $qBase(['pagina' => $pagina - 1]); ?>" title="Anterior"><i class="fas fa-angle-left"></i> Anterior</a>
                        <?php endif; ?>
                        <?php $ant = 0; ?>
                        <?php foreach ($ventana as $p): ?>
                            <?php if ($p - $ant > 1): ?><span class="pagination-ellipsis">…</span><?php endif; ?>
                            <?php if ($p === $pagina): ?>
                                <span class="pagination-link active"><?php echo $p; ?></span>
                            <?php else: ?>
                                <a class="pagination-link" href="<?php echo $qBase(['pagina' => $p]); ?>"><?php echo $p; ?></a>
                            <?php endif; ?>
                            <?php $ant = $p; ?>
                        <?php endforeach; ?>
                        <?php if ($pagina < $totalPaginas): ?>
                            <a class="pagination-link pagination-nav" href="<?php echo $qBase(['pagina' => $pagina + 1]); ?>" title="Siguiente">Siguiente <i class="fas fa-angle-right"></i></a>
                            <a class="pagination-link pagination-nav" href="<?php echo $qBase(['pagina' => $totalPaginas]); ?>" title="Última página"><i class="fas fa-angle-double-right"></i></a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
