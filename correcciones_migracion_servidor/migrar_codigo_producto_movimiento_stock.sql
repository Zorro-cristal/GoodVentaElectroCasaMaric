-- Casa Maric. Ejecutar una vez antes de usar el ajuste y la cancelacion actualizados.
USE syscvxco_casamaric;

-- Mismo tipo, juego de caracteres y cotejamiento que producto.cod_producto.
ALTER TABLE movimiento_stock
    MODIFY COLUMN cod_productoFK VARCHAR(45)
    CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;
