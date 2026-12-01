<?php

/*
|--------------------------------------------------------------------------
| Rutas de la postulación (feature 005, R-82)
|--------------------------------------------------------------------------
|
| Prefijo `/{municipalidad}/convocatorias/{convocatoria}/postulacion`, nombre
| `postulacion.` y middleware `auth`, `verified`, `municipalidad`,
| `rol:postulante`, `sin.cache` y `leer.primary`, registrados en
| bootstrap/app.php antes del portal. La municipalidad la fija
| ResolverMunicipalidad desde el identificador corto. La postulación nunca va
| en la ruta: es la del postulante en sesión para esa convocatoria
| (`Postulacion::delPostulanteEn()`), y todo lo demás sale de sus relaciones.
|
*/
