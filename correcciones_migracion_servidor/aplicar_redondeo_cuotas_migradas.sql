-- MariaDB 10.2+ | Seleccionar la base de Casa Maric e importar el archivo completo.
-- Vista previa: dejar 0. Para aplicar: cambiar a 1 y ejecutar en una conexión
-- dedicada, durante una pausa de cobros y ediciones de ventas.
-- El importe nominal sube al guaraní superior. Se compensa cada aumento y,
-- cuando el plan anterior excedía el precio, se compensa también ese residuo.
-- Si el plan redondeado anterior ya estaba por debajo del precio, se conserva
-- ese capital para que el redondeo no genere una deuda nueva.
-- Solo se aplican planes verificables sin descuentos ni intereses previos.
-- No se insertan ni se cambian pagos, recibos, entregas ni precios de venta.

SET @aplicar_redondeo_casamario = 1;

DELIMITER $$
BEGIN NOT ATOMIC
    DECLARE permiso INT DEFAULT 0;
    DECLARE nombre_lock VARCHAR(64);
    DECLARE lote CHAR(36);
    DECLARE esperadas INT DEFAULT 0;
    DECLARE actualizadas INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        DROP TEMPORARY TABLE IF EXISTS tmp_redondeo_cambio, tmp_redondeo_venta,
            tmp_redondeo_cuota, tmp_redondeo_origen;
        IF permiso = 1 THEN DO RELEASE_LOCK(nombre_lock); END IF;
        RESIGNAL;
    END;

    IF DATABASE() IS NULL OR @aplicar_redondeo_casamario IS NULL
        OR @aplicar_redondeo_casamario NOT IN (0, 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seleccione la base y use aplicar = 0 o 1';
    END IF;

    IF @aplicar_redondeo_casamario = 1 THEN
        SET nombre_lock = CONCAT(LEFT(DATABASE(), 37), ':redondeo_cuotas_migradas');
        SELECT GET_LOCK(nombre_lock, 0) INTO permiso;
        IF COALESCE(permiso, 0) <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hay otro ajuste de redondeo en ejecución';
        END IF;

        CREATE TABLE IF NOT EXISTS _respaldo_redondeo_cuotas_migradas (
            lote CHAR(36) NOT NULL,
            cod_venta INT NOT NULL,
            idcredito INT NOT NULL,
            cuota_origen INT NOT NULL,
            monto_anterior INT NOT NULL,
            monto_nuevo INT NOT NULL,
            descuento_anterior INT NOT NULL,
            ajuste_redondeo INT NOT NULL,
            capital_almacenado_anterior INT NULL,
            total_anterior INT NULL,
            estado_anterior VARCHAR(45) NULL,
            capital_nuevo INT NOT NULL,
            abonos INT NOT NULL,
            fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (idcredito),
            KEY (lote, cod_venta)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        IF (SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
                AND TABLE_NAME IN ('venta', 'credito', 'pago', 'regularizacion_historica_cuota',
                    'cancelaciones', '_respaldo_redondeo_cuotas_migradas')) <> 6 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las tablas del ajuste deben usar InnoDB';
        END IF;
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_redondeo_cambio, tmp_redondeo_venta,
        tmp_redondeo_cuota, tmp_redondeo_origen;

    IF @aplicar_redondeo_casamario = 1 THEN
        SET TRANSACTION ISOLATION LEVEL SERIALIZABLE;
        START TRANSACTION;
    ELSE
        SET TRANSACTION ISOLATION LEVEL REPEATABLE READ;
        -- MariaDB no permite materializar las tablas temporales en modo READ ONLY.
        START TRANSACTION WITH CONSISTENT SNAPSHOT;
    END IF;

    CREATE TEMPORARY TABLE tmp_redondeo_origen (PRIMARY KEY (cuota_origen)) ENGINE=InnoDB AS
    SELECT CAST(payment_id AS UNSIGNED) AS cuota_origen,
        CAST(sale_id AS UNSIGNED) AS venta_origen,
        CAST(due_amount AS DECIMAL(20,4)) AS nominal,
        COUNT(*) OVER (PARTITION BY sale_id) AS cantidad_original,
        SUM(CAST(due_amount AS DECIMAL(20,4))) OVER (PARTITION BY sale_id) AS plan_original
    FROM _mig_cm_src_ospos_sales_payments_credit
    WHERE CAST(due_amount AS DECIMAL(20,4)) > 0;

    CREATE TEMPORARY TABLE tmp_redondeo_cuota (
        PRIMARY KEY (idcredito), KEY (cod_venta)
    ) ENGINE=InnoDB AS
    SELECT v.cod_venta, mv.source_sale_id AS venta_origen, v.total_venta AS precio,
        c.idcredito, mc.source_payment_id AS cuota_origen, c.plazo, c.fechapago,
        c.Monto AS monto_anterior, c.descuento AS descuento_guardado,
        COALESCE(c.descuento, 0) AS descuento_anterior, c.Esado AS estado_anterior,
        c.total AS total_anterior, c.totaldeuda AS capital_almacenado_anterior,
        o.nominal AS monto_origen, o.plan_original, o.cantidad_original,
        COALESCE(p.abonos, 0) + COALESCE(r.abonos, 0) AS abonos,
        CASE
            WHEN UPPER(TRIM(COALESCE(c.tipo, ''))) = 'CUOTAS'
                AND UPPER(TRIM(COALESCE(c.plazo, ''))) NOT IN ('ENTREGA', 'CONTADO')
                THEN 1 ELSE 0
        END AS es_cuota,
        UPPER(TRIM(COALESCE(c.tipo, ''))) = 'ENTREGA'
            OR UPPER(TRIM(COALESCE(c.plazo, ''))) = 'ENTREGA' AS es_entrega,
        CASE
            WHEN COALESCE(c.interes, 0) <> 0 OR COALESCE(c.totalinteres, 0) <> 0
                OR COALESCE(c.deudaInteres, 0) <> 0 OR COALESCE(c.descuentoInteres, 0) <> 0
                OR UPPER(TRIM(COALESCE(c.anulado, ''))) NOT IN ('', 'NO', '0')
                OR COALESCE(p.anulados, 0) > 0 OR COALESCE(p.otra_venta, 0) > 0
                THEN 1 ELSE 0
        END AS tiene_excepcion
    FROM migracion_casamario_venta AS mv
    JOIN venta AS v ON v.cod_venta = mv.target_venta_id
    JOIN credito AS c ON c.cod_venta = v.cod_venta
    LEFT JOIN migracion_casamario_credito AS mc
        ON mc.target_credito_id = c.idcredito AND mc.target_venta_id = v.cod_venta
    LEFT JOIN tmp_redondeo_origen AS o
        ON o.cuota_origen = mc.source_payment_id AND o.venta_origen = mv.source_sale_id
    LEFT JOIN (
        SELECT p.cod_creditoFK, SUM(IF(p.Tipo = 'Pago Cuota', p.Monto, 0)) AS abonos,
            SUM(UPPER(TRIM(COALESCE(p.anulado, ''))) NOT IN ('', 'NO', '0')) AS anulados,
            SUM(NOT (p.cod_venta_fk <=> c.cod_venta)) AS otra_venta
        FROM pago AS p
        JOIN credito AS c ON c.idcredito = p.cod_creditoFK
        GROUP BY p.cod_creditoFK
    ) AS p ON p.cod_creditoFK = c.idcredito
    LEFT JOIN (
        SELECT idcredito, SUM(importe) AS abonos
        FROM regularizacion_historica_cuota
        WHERE anulada_en IS NULL AND clave_activa = clave_regularizacion
            AND credito_activo = idcredito AND venta_activa = cod_venta AND importe > 0
        GROUP BY idcredito
    ) AS r ON r.idcredito = c.idcredito
    WHERE v.TipoVenta = 'CREDITO' AND v.estado = 'Activo' AND v.total_venta > 0
        AND UPPER(TRIM(COALESCE(v.anulado, ''))) IN ('', 'NO', '0')
        AND NOT EXISTS (SELECT 1 FROM cancelaciones AS ca WHERE ca.cod_venta = v.cod_venta)
        AND UPPER(TRIM(COALESCE(c.Esado, ''))) <> 'INACTIVO' AND c.Monto > 0;

    CREATE TEMPORARY TABLE tmp_redondeo_venta (PRIMARY KEY (cod_venta)) ENGINE=InnoDB AS
    SELECT resumen.*,
        CASE
            WHEN plan_nuevo = plan_anterior AND plan_nuevo - descuento_anterior <= precio
                THEN 'SIN_CAMBIO'
            WHEN cantidad <> cantidad_original OR faltan_vinculos > 0
                OR ABS(plan_original - precio) > 1 OR importes_editados > 0
                THEN 'REVISAR_ORIGEN_O_PLAN'
            WHEN excepciones > 0 OR descuento_anterior <> 0 OR sobrantes_de_pago > 0
                THEN 'REVISAR_MOVIMIENTOS_O_DESCUENTOS'
            WHEN GREATEST(0, plan_anterior - precio) > capacidad_ajuste
                THEN 'REVISAR_DISTRIBUCION'
            ELSE 'APLICABLE'
        END AS resultado
    FROM (
        SELECT cod_venta, MIN(venta_origen) AS venta_origen, MAX(precio) AS precio,
            COUNT(*) AS cantidad, MAX(cantidad_original) AS cantidad_original,
            MAX(plan_original) AS plan_original, SUM(monto_anterior) AS plan_anterior,
            SUM(descuento_anterior) AS descuento_anterior, SUM(abonos) AS abonos,
            SUM(IF(es_cuota = 1, COALESCE(CEILING(monto_origen), monto_anterior), monto_anterior)) AS plan_nuevo,
            SUM(monto_origen IS NULL) AS faltan_vinculos,
            SUM(CASE
                WHEN es_cuota = 1 AND monto_anterior IN (ROUND(monto_origen, 0), CEILING(monto_origen)) THEN 0
                WHEN es_cuota = 0 AND monto_anterior = CEILING(monto_origen)
                    AND es_entrega = 1 THEN 0
                ELSE 1
            END) AS importes_editados,
            SUM(tiene_excepcion) AS excepciones,
            SUM(abonos < 0 OR abonos > monto_anterior - descuento_anterior) AS sobrantes_de_pago,
            SUM(IF(es_cuota = 1, GREATEST(0, monto_anterior - abonos), 0)) AS capacidad_ajuste
        FROM tmp_redondeo_cuota
        GROUP BY cod_venta
        HAVING plan_nuevo <> plan_anterior OR plan_nuevo - SUM(descuento_anterior) <> precio
    ) AS resumen;

    CREATE TEMPORARY TABLE tmp_redondeo_cambio (PRIMARY KEY (idcredito), KEY (cod_venta)) ENGINE=InnoDB AS
    SELECT propuesta.*, monto_nuevo - ajuste_redondeo - abonos AS capital_nuevo
    FROM (
        SELECT capacidad.*,
            ajuste_minimo_cuota + GREATEST(0, LEAST(capacidad_restante,
                exceso_restante - SUM(capacidad_restante) OVER (
                    PARTITION BY cod_venta ORDER BY fechapago DESC, idcredito DESC
                    ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                ) + capacidad_restante)) AS ajuste_redondeo
        FROM (
            SELECT base.*, monto_nuevo - abonos - ajuste_minimo_cuota AS capacidad_restante
            FROM (
                SELECT c.*,
                    CEILING(monto_origen) AS monto_nuevo,
                    CEILING(monto_origen) - monto_anterior AS ajuste_minimo_cuota,
                    GREATEST(0, v.plan_anterior - v.precio) AS exceso_restante
                FROM tmp_redondeo_cuota AS c
                JOIN tmp_redondeo_venta AS v ON v.cod_venta = c.cod_venta AND v.resultado = 'APLICABLE'
                WHERE c.es_cuota = 1
            ) AS base
        ) AS capacidad
    ) AS propuesta
    WHERE monto_anterior <> monto_nuevo OR ajuste_redondeo > 0;

    IF EXISTS (
        SELECT v.cod_venta FROM tmp_redondeo_venta AS v
        LEFT JOIN tmp_redondeo_cambio AS c ON c.cod_venta = v.cod_venta
        WHERE v.resultado = 'APLICABLE'
        GROUP BY v.cod_venta, v.plan_anterior, v.precio
        HAVING v.plan_anterior + COALESCE(SUM(c.monto_nuevo - c.monto_anterior - c.ajuste_redondeo), 0)
                <> LEAST(v.precio, v.plan_anterior)
            OR SUM(c.capital_nuevo < 0 OR c.capital_nuevo > c.monto_anterior - c.abonos) > 0
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La propuesta no concilia el precio o reabre cuotas pagadas';
    END IF;

    SELECT resultado, COUNT(*) AS ventas,
        SUM(IF(resultado = 'APLICABLE', plan_nuevo - LEAST(precio, plan_anterior), 0)) AS ajuste_redondeo_gs
    FROM tmp_redondeo_venta
    GROUP BY resultado;

    SELECT venta_origen, cod_venta, precio, plan_anterior, plan_nuevo, abonos,
        plan_nuevo - precio AS exceso_nominal,
        IF(resultado = 'APLICABLE', LEAST(precio, plan_anterior), NULL) AS plan_neto_propuesto,
        resultado
    FROM tmp_redondeo_venta
    ORDER BY resultado, cod_venta;

    SELECT venta_origen, cod_venta, idcredito, plazo, monto_origen, monto_anterior, monto_nuevo,
        abonos, ajuste_redondeo, GREATEST(0, monto_anterior - descuento_anterior - abonos) AS capital_anterior,
        capital_nuevo
    FROM tmp_redondeo_cambio
    ORDER BY cod_venta, idcredito;

    SELECT COUNT(*) INTO esperadas FROM tmp_redondeo_cambio;

    IF @aplicar_redondeo_casamario = 1 THEN
        SET lote = UUID();
        INSERT INTO _respaldo_redondeo_cuotas_migradas
            (lote, cod_venta, idcredito, cuota_origen, monto_anterior, monto_nuevo, descuento_anterior,
            ajuste_redondeo, capital_almacenado_anterior, total_anterior, estado_anterior, capital_nuevo, abonos)
        SELECT lote, cod_venta, idcredito, cuota_origen, monto_anterior, monto_nuevo, descuento_anterior,
            ajuste_redondeo, capital_almacenado_anterior, total_anterior, estado_anterior, capital_nuevo, abonos
        FROM tmp_redondeo_cambio;

        UPDATE credito AS c
        JOIN tmp_redondeo_cambio AS x ON x.idcredito = c.idcredito AND x.cod_venta = c.cod_venta
        JOIN venta AS v ON v.cod_venta = c.cod_venta AND v.total_venta = x.precio
        SET c.Monto = x.monto_nuevo,
            c.descuento = x.descuento_anterior + x.ajuste_redondeo,
            c.total = x.capital_nuevo, c.totaldeuda = x.capital_nuevo,
            c.Esado = IF(x.capital_nuevo = 0, 'Pagado', 'Pendiente')
        WHERE c.Monto = x.monto_anterior AND c.descuento <=> x.descuento_guardado
            AND c.total <=> x.total_anterior AND c.totaldeuda <=> x.capital_almacenado_anterior
            AND c.Esado <=> x.estado_anterior
            AND v.estado = 'Activo' AND UPPER(TRIM(COALESCE(v.anulado, ''))) IN ('', 'NO', '0')
            AND NOT EXISTS (SELECT 1 FROM cancelaciones AS ca WHERE ca.cod_venta = v.cod_venta)
            AND COALESCE(c.interes, 0) = 0 AND COALESCE(c.totalinteres, 0) = 0
            AND COALESCE(c.deudaInteres, 0) = 0 AND COALESCE(c.descuentoInteres, 0) = 0
            AND x.abonos = COALESCE((
                SELECT SUM(p.Monto) FROM pago AS p WHERE p.cod_creditoFK = x.idcredito AND p.Tipo = 'Pago Cuota'
            ), 0) + COALESCE((
                SELECT SUM(r.importe) FROM regularizacion_historica_cuota AS r
                WHERE r.idcredito = x.idcredito AND r.cod_venta = x.cod_venta AND r.anulada_en IS NULL
                    AND r.clave_activa = r.clave_regularizacion AND r.credito_activo = r.idcredito
                    AND r.venta_activa = r.cod_venta AND r.importe > 0
            ), 0);

        SET actualizadas = ROW_COUNT();
        IF actualizadas <> esperadas THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los datos cambiaron durante la preparación; ajuste cancelado';
        END IF;

        COMMIT;
        DO RELEASE_LOCK(nombre_lock);
        SET permiso = 0;
    ELSE
        ROLLBACK;
    END IF;

    DROP TEMPORARY TABLE tmp_redondeo_cambio, tmp_redondeo_venta,
        tmp_redondeo_cuota, tmp_redondeo_origen;

    SELECT IF(@aplicar_redondeo_casamario = 1, 'APLICADO', 'VISTA_PREVIA') AS modo,
        esperadas AS cuotas_en_propuesta, actualizadas AS cuotas_actualizadas, lote AS lote_respaldo;
END$$
DELIMITER ;
