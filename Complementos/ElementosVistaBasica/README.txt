VISTA PREVIA LOCAL DE GESTALO - NO ES EL MODULO DE PRODUCCION

Este directorio contiene una copia del panel del anfitrion y del modulo,
ademas de dobles de sesion y datos sinteticos en MySQL temporal. No
debe conectarse con bases reales ni conserva cambios. Simula el panel, el
calendario y las paginas implementadas; no valida una sesion ni la integracion
real. El calendario no guarda reservas y otras secciones estan en construccion.

Requisitos: PHP 8.2 o compatible con mbstring y pdo_mysql, y un servidor
MySQL 8.4 exclusivo para pruebas en 127.0.0.1. Configurar en el entorno
GESTALO_PREVIEW_DB_PORT, GESTALO_PREVIEW_DB_USER y GESTALO_PREVIEW_DB_PASS.
La cuenta debe poder crear y eliminar bases, vistas y procedimientos. Las
pruebas tambien necesitan crear triggers. No usar credenciales de produccion.
Cada solicitud crea una base temporal aleatoria gestalo_preview_ y la
elimina al finalizar; ante una terminacion abrupta puede quedar una base
temporal que debe revisar un administrador del servidor de pruebas.
Desde la raiz de este proyecto, iniciar:

  php -S 127.0.0.1:8089 -t . Complementos\ElementosVistaBasica\router.php

Abrir http://127.0.0.1:8089/Complementos/ElementosVistaBasica/ModoAnfitrion/vistaAnfitrion.php
y detener el servidor con Ctrl+C. Usar otro
puerto si el indicado esta ocupado. El router limita los archivos servidos;
no ejecutar esta vista previa con otro servidor ni publicarla en red. La
sesion es ficticia, no protege informacion y permite acceso a cualquier
usuario local. El panel acepta IPv4 privadas si el servidor escucha en la
red, y bloquea solicitudes reenviadas; mantenlo ligado a localhost.

La copia del panel y del modulo es una instantanea: los cambios posteriores
en el anfitrion o en Modulos/GESTALO no se reflejan automaticamente. Para
actualizarla, revisar y copiar de nuevo los archivos correspondientes,
conservando las adaptaciones de esta vista previa.

No copiar este directorio al anfitrion ni reutilizar sus dobles de sesion o
conexion en produccion. Para instalar el modulo real consultar
Modulos/GESTALO/README.txt. La vista previa no prueba la licencia real,
las autorizaciones reales ni la integracion con la base de produccion.
