-- Instalacion unica sobre el esquema GESTALO existente. No crea ni altera tablas.
-- Requiere la base empresas en el mismo servidor y una cuenta instaladora
-- con SELECT sobre sus tablas modulos y empresas_modulos.
-- Las vistas no sustituyen la autorizacion y el filtrado por empresa.

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_empresas AS
SELECT idEmpresa
FROM empresas;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_modulos AS
SELECT em.idEmpresa, em.habilitado, em.licenciaExpira, m.nombreModulo
FROM empresas.empresas_modulos em
INNER JOIN empresas.modulos m ON m.idModulo = em.idModulo;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_inmuebles AS
SELECT idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria,
       habilitado, esAlojamiento, eliminado, fechaEliminacion
FROM inmuebles;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_alojamientos AS
SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, tipoMoneda,
       precio, disponible, habilitado, descripcion, eliminado, fechaEliminacion
FROM alojamientos;

-- Para instalaciones existentes con esta vista antigua, aplicar
-- actualizar_vw_gestalo_estancias.sql en vez de volver a ejecutar este archivo.
CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias AS
SELECT idEstancia, idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn,
       previstoCheckOut, checkIn, checkOut, estado
FROM estancias;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_plataformas AS
SELECT idPlataforma, nombrePlataforma
FROM plataformas;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_empresas_plataformas AS
SELECT idEmpresa, idPlataforma, habilitado
FROM empresas_plataformas;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_empresas_plataformas_configuracion AS
SELECT idConfiguracion, idEmpresa, idPlataforma, modalidadCobro, porcentaje,
       monto, moneda, frecuenciaCobro, metodoPagoCargo, referenciaPagoExterna,
       vigenteDesde, vigenteHasta, condiciones
FROM empresas_plataformas_configuracion;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_huespedes AS
SELECT idHuesped, idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
       fechaNacimiento, nacionalidad, telefono, correo, direccion, vetado
FROM huespedes;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal AS
SELECT idPersonal, idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
       fechaNacimiento, nacionalidad, telefono, correo, direccion, habilitado, eliminado, fechaEliminacion
FROM personal;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_tarea AS
SELECT idTarea, idEmpresa, idPersonal, idEstancia, fechaYHora, descripcion, estado, eliminado, fechaEliminacion
FROM personal_tarea;

-- Ejecutar dentro de una transaccion activa antes de validar y escribir.
DELIMITER $$
CREATE PROCEDURE sp_gestalo_bloquear_plataformas()
SQL SECURITY DEFINER
BEGIN
    SELECT idPlataforma, nombrePlataforma
    FROM plataformas
    ORDER BY idPlataforma
    FOR UPDATE;
END$$

CREATE PROCEDURE sp_gestalo_bloquear_empresa(IN p_idEmpresa INT)
SQL SECURITY DEFINER
BEGIN
    SELECT idEmpresa
    FROM empresas
    WHERE idEmpresa = p_idEmpresa
    FOR UPDATE;
END$$
DELIMITER ;
