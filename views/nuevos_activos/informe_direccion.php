<?php
$page_title = 'Informe por Dirección - Nuevos Activos';
require_once __DIR__ . '/../layout/header.php';
$meses = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$mesNombre = $meses[$mes] ?? '';
$dirTitulo = $direccion ?: 'Todas las Direcciones';
?>
<div class="page-header">
    <h1><i class="fas fa-sitemap"></i> Informe por Dirección</h1>
    <div class="header-actions">
        <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Volver</a>
        <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=informe_direccion&direccion=<?php echo urlencode($direccion); ?>&mes=<?php echo urlencode((string)$mes); ?>&anio=<?php echo urlencode((string)$anio); ?>&desde=<?php echo urlencode($_GET['desde'] ?? ''); ?>&hasta=<?php echo urlencode($_GET['hasta'] ?? ''); ?>&exportar=1&formato=xls" class="btn btn-success"><i class="fas fa-file-excel"></i> Exportar Excel</a>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-filter"></i> Filtros de Informe</h3>
    </div>
    <div class="card-body">
        <form method="GET" action="<?php echo BASE_URL; ?>index.php" class="filters-form">
            <input type="hidden" name="action" value="nuevos_activos">
            <input type="hidden" name="subaction" value="informe_direccion">
            <div class="form-grid" style="display:grid; grid-template-columns: repeat(auto-fit,minmax(180px,1fr)); gap:1rem;">
                <div class="form-group">
                    <label>Dirección</label>
                    <select name="direccion">
                        <option value="">Todas las direcciones</option>
                        <?php foreach ($direcciones ?? [] as $d): ?>
                            <option value="<?php echo htmlspecialchars($d); ?>" <?php echo ($direccion === $d) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($d); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Mes</label>
                    <select name="mes">
                        <option value="">(Usar rango)</option>
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?php echo $m; ?>" <?php echo ((string)$mes === (string)$m) ? 'selected' : ''; ?>><?php echo $meses[$m]; ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Año</label>
                    <select name="anio">
                        <option value="">(Usar rango)</option>
                        <?php for ($y = date('Y') - 5; $y <= date('Y') + 1; $y++): ?>
                            <option value="<?php echo $y; ?>" <?php echo ((string)$anio === (string)$y) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Desde (fecha registro)</label>
                    <input type="date" name="desde" value="<?php echo htmlspecialchars($_GET['desde'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Hasta (fecha registro)</label>
                    <input type="date" name="hasta" value="<?php echo htmlspecialchars($_GET['hasta'] ?? ''); ?>">
                </div>
                <div class="form-group" style="align-self:end;">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Generar Informe</button>
                </div>
            </div>
            <?php if (!empty($direccion) || !empty($_GET['desde']) || !empty($_GET['hasta']) || !empty($mes) || !empty($anio)): ?>
            <div style="margin-top:.75rem; display:flex; gap:.5rem; flex-wrap:wrap;">
                <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=informe_direccion&direccion=<?php echo urlencode($direccion); ?>&mes=<?php echo urlencode((string)$mes); ?>&anio=<?php echo urlencode((string)$anio); ?>&desde=<?php echo urlencode($_GET['desde'] ?? ''); ?>&hasta=<?php echo urlencode($_GET['hasta'] ?? ''); ?>&exportar=1&formato=xls" class="btn btn-success"><i class="fas fa-file-excel"></i> Exportar Excel (.xls)</a>
                <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=informe_direccion&direccion=<?php echo urlencode($direccion); ?>&mes=<?php echo urlencode((string)$mes); ?>&anio=<?php echo urlencode((string)$anio); ?>&desde=<?php echo urlencode($_GET['desde'] ?? ''); ?>&hasta=<?php echo urlencode($_GET['hasta'] ?? ''); ?>&exportar=1&formato=pdf" target="_blank" class="btn btn-danger"><i class="fas fa-file-pdf"></i> Exportar PDF</a>
                <a href="<?php echo BASE_URL; ?>index.php?action=nuevos_activos&subaction=informe_direccion" class="btn btn-secondary">Limpiar</a>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if (!empty($indicadores)): ?>
<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-chart-pie"></i> Indicadores - <?php echo htmlspecialchars($dirTitulo); ?></h3>
    </div>
    <div class="card-body">
        <div class="stats-grid">
            <div class="stat-card stat-info">
                <div class="stat-content">
                    <h3><?php echo number_format((int)($indicadores['totales']['total_activos'] ?? 0)); ?></h3>
                    <p>Total Activos</p>
                </div>
            </div>
            <div class="stat-card stat-success">
                <div class="stat-content">
                    <h3><?php echo number_format((float)($indicadores['totales']['valor_total'] ?? 0), 2); ?></h3>
                    <p>Valor Total</p>
                </div>
            </div>
            <div class="stat-card stat-warning">
                <div class="stat-content">
                    <h3><?php echo number_format((float)($indicadores['totales']['dep_total'] ?? 0), 2); ?></h3>
                    <p>Depreciación Acumulada</p>
                </div>
            </div>
            <div class="stat-card stat-primary">
                <div class="stat-content">
                    <h3><?php echo number_format((float)($indicadores['totales']['vl_total'] ?? 0), 2); ?></h3>
                    <p>Valor en Libros</p>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Estado</th>
                        <th>Total Activos</th>
                        <th>Valor Total</th>
                        <th>Depreciación Acum.</th>
                        <th>Valor Libro</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($indicadores['porEstado'] ?? [] as $e): ?>
                    <tr>
                        <td><?php echo htmlspecialchars(NuevoActivo::estados()[$e['estado']] ?? $e['estado']); ?></td>
                        <td><?php echo number_format((int)$e['total']); ?></td>
                        <td><?php echo number_format((float)$e['valor_total'], 2); ?></td>
                        <td><?php echo number_format((float)$e['dep_acumulada'], 2); ?></td>
                        <td><?php echo number_format((float)$e['valor_libro_total'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="charts-grid" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap:1.5rem; margin-top:2rem;">
            <div style="background:#fff; padding:1rem; border-radius:8px; border:1px solid #e2e8f0;">
                <canvas id="chartEstado" width="300" height="300"></canvas>
            </div>
            <div style="background:#fff; padding:1rem; border-radius:8px; border:1px solid #e2e8f0;">
                <canvas id="chartValor" width="300" height="300"></canvas>
            </div>
            <div style="background:#fff; padding:1rem; border-radius:8px; border:1px solid #e2e8f0;">
                <canvas id="chartDep" width="300" height="300"></canvas>
            </div>
        </div>
    </div>
</div>
<?php else: ?>
<div class="alert alert-info">
    <i class="fas fa-info-circle"></i>
    <p>No hay datos para mostrar con los filtros seleccionados.</p>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Chart: Distribución por Estado
    const ctxEstado = document.getElementById('chartEstado');
    if (ctxEstado) {
        const estados = <?php echo json_encode(array_column($indicadores['porEstado'] ?? [], 'estado')); ?>;
        const totales = <?php echo json_encode(array_column($indicadores['porEstado'] ?? [], 'total')); ?>;
        new Chart(ctxEstado, {
            type: 'doughnut',
            data: {
                labels: estados.map(e => e ? (<?php echo json_encode(NuevoActivo::estados()); ?>[e] || e) : 'Sin estado'),
                datasets: [{
                    data: totales,
                    backgroundColor: ['#10b981','#f59e0b','#ef4444','#6b7280','#3b82f6','#8b5cf6','#ec4899','#14b8a6'],
                    borderWidth: 2
                }]
            },
            options: { responsive: true, plugins: { legend: { position: 'bottom' }, title: { display: true, text: 'Activos por Estado' } } }
        });
    }

    // Chart: Valores por Estado (barra)
    const ctxValor = document.getElementById('chartValor');
    if (ctxValor) {
        const estadosV = <?php echo json_encode(array_column($indicadores['porEstado'] ?? [], 'estado')); ?>;
        const valores = <?php echo json_encode(array_column($indicadores['porEstado'] ?? [], 'valor_total')); ?>;
        new Chart(ctxValor, {
            type: 'bar',
            data: {
                labels: estadosV.map(e => e ? (<?php echo json_encode(NuevoActivo::estados()); ?>[e] || e) : 'Sin estado'),
                datasets: [{
                    label: 'Valor Total',
                    data: valores,
                    backgroundColor: '#3b82f6'
                }]
            },
            options: { responsive: true, plugins: { legend: { display: false }, title: { display: true, text: 'Valor por Estado' } }, scales: { y: { beginAtZero: true } } }
        });
    }

    // Chart: Depreciación por Estado
    const ctxDep = document.getElementById('chartDep');
    if (ctxDep) {
        const estadosD = <?php echo json_encode(array_column($indicadores['porEstado'] ?? [], 'estado')); ?>;
        const deps = <?php echo json_encode(array_column($indicadores['porEstado'] ?? [], 'dep_acumulada')); ?>;
        new Chart(ctxDep, {
            type: 'bar',
            data: {
                labels: estadosD.map(e => e ? (<?php echo json_encode(NuevoActivo::estados()); ?>[e] || e) : 'Sin estado'),
                datasets: [{
                    label: 'Depreciación Acumulada',
                    data: deps,
                    backgroundColor: '#ef4444'
                }]
            },
            options: { responsive: true, plugins: { legend: { display: false }, title: { display: true, text: 'Depreciación Acumulada por Estado' } }, scales: { y: { beginAtZero: true } } }
        });
    }
});
</script>
<?php require_once __DIR__ . '/../layout/footer.php'; ?>
