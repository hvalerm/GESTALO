Desarrollo - resumenes de sesion

Esta carpeta guarda un resumen por sesion de trabajo. Su proposito es que
otro agente pueda entender los cambios realizados y continuar el proceso
sin cargar todo el chat de la sesion anterior.

Flujo obligatorio al iniciar una nueva sesion
---------------------------------------------
1. Preguntar al usuario que submenu se va a desarrollar.
2. Preguntar el nombre del archivo donde se guardara el resumen de la
   sesion (dentro de esta carpeta).
3. Actualizar ese archivo tras cada accion completada, no solo al final.

Contenido esperado de cada resumen
----------------------------------
- Submenu u objetivo en desarrollo y fecha de la sesion.
- Cambios realizados: archivos creados/modificados/movidos y por que.
- Decisiones tomadas con el usuario (y alternativas descartadas).
- Validaciones ejecutadas (pruebas, navegador) y su resultado.
- Estado actual y pasos pendientes para que otro agente continue.

Notas
-----
- Esta carpeta es documentacion interna del repositorio: no se copia al
  anfitrion con el modulo desplegable Modulos/GESTALO.
- Mantener los resumenes concisos y actualizados; un archivo por sesion,
  con el nombre que indique el usuario.
