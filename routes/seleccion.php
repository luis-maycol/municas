<?php

/*
|--------------------------------------------------------------------------
| Rutas de selección: RRHH y comité (feature 005, R-90)
|--------------------------------------------------------------------------
|
| Prefijo `/{municipalidad:slug}/seleccion`, nombre `seleccion.` y middleware
| `auth`, `municipalidad`, `rol:rrhh,evaluador`, `sin.cache` y `leer.primary`,
| registrados en bootstrap/app.php antes del portal. PostulacionPolicy decide
| antes y después del cierre con la hora de la BD y la vigencia del comité.
|
*/
