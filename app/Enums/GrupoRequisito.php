<?php

namespace App\Enums;

/**
 * Grupo de un requisito del perfil del puesto (FR-003). Cada requisito es un ítem que la
 * evaluación curricular marcará como «cumple» o «no cumple».
 */
enum GrupoRequisito: string
{
    case Formacion = 'formacion';
    case ExperienciaGeneral = 'experiencia_general';
    case ExperienciaEspecifica = 'experiencia_especifica';
    case Cursos = 'cursos';
    case Conocimientos = 'conocimientos';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Formacion => 'Formación académica',
            self::ExperienciaGeneral => 'Experiencia general',
            self::ExperienciaEspecifica => 'Experiencia específica',
            self::Cursos => 'Cursos o especializaciones',
            self::Conocimientos => 'Conocimientos',
        };
    }
}
