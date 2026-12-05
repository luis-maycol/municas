import {
    ArrowLeftRight,
    Building2,
    CreditCard,
    FilePen,
    Files,
    FileText,
    Gauge,
    History,
    LayoutGrid,
    Presentation,
    UserRound,
    UserX,
    Users,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { inicio as resumen } from '@/routes/admin';
import { index as auditoriaDePlataforma } from '@/routes/admin/auditoria';
import { index as cambiosDePlan } from '@/routes/admin/cambios-plan';
import { index as correcciones } from '@/routes/admin/correcciones';
import { index as demos } from '@/routes/admin/demos';
import { index as eliminaciones } from '@/routes/admin/eliminaciones';
import { index as metricas } from '@/routes/admin/metricas';
import { index as municipalidades } from '@/routes/admin/municipalidades';
import { index as planes } from '@/routes/admin/planes';
import { show as perfilDelPostulante } from '@/routes/postulante/perfil';
import { index as misPostulaciones } from '@/routes/postulante/postulaciones';
import { index as auditoria } from '@/routes/rrhh/auditoria';
import { index as convocatorias } from '@/routes/rrhh/convocatorias';
import { show as miPlan } from '@/routes/rrhh/plan';
import { index as usuarios } from '@/routes/rrhh/usuarios';
import type { NavItem } from '@/types';
import type { User } from '@/types/auth';

export type SeccionDelMenu = {
    titulo: string;
    items: NavItem[];
};

/**
 * Menú lateral agrupado por secciones según el rol (prototipo v2 `admin-resumen.html`). Solo
 * ordena y agrupa: cada ítem apunta a la misma ruta de antes y el servidor sigue decidiendo
 * los permisos.
 */
export function seccionesDelMenu(
    rol: User['rol'],
    municipalidadSlug: string | null | undefined,
): SeccionDelMenu[] {
    if (rol === 'super_admin') {
        return [
            {
                titulo: 'Plataforma',
                items: [
                    { title: 'Resumen', href: resumen(), icon: LayoutGrid },
                    {
                        title: 'Municipalidades',
                        href: municipalidades(),
                        icon: Building2,
                    },
                    {
                        title: 'Planes y precios',
                        href: planes(),
                        icon: CreditCard,
                    },
                ],
            },
            {
                titulo: 'Solicitudes',
                items: [
                    {
                        title: 'Correcciones',
                        href: correcciones(),
                        icon: FilePen,
                    },
                    {
                        title: 'Eliminaciones',
                        href: eliminaciones(),
                        icon: UserX,
                    },
                    {
                        title: 'Cambios de plan',
                        href: cambiosDePlan(),
                        icon: ArrowLeftRight,
                    },
                    {
                        title: 'Solicitudes de demo',
                        href: demos(),
                        icon: Presentation,
                    },
                ],
            },
            {
                titulo: 'Supervisión',
                items: [
                    { title: 'Métricas', href: metricas(), icon: Gauge },
                    {
                        title: 'Auditoría',
                        href: auditoriaDePlataforma(),
                        icon: History,
                    },
                ],
            },
        ];
    }

    const inicio: NavItem = {
        title: 'Inicio',
        href: dashboard(),
        icon: LayoutGrid,
    };

    if (rol === 'postulante') {
        return [
            {
                titulo: 'Mi cuenta',
                items: [
                    inicio,
                    {
                        title: 'Mi perfil',
                        href: perfilDelPostulante(),
                        icon: UserRound,
                    },
                    {
                        title: 'Mis postulaciones',
                        href: misPostulaciones(),
                        icon: Files,
                    },
                ],
            },
        ];
    }

    const secciones: SeccionDelMenu[] = [
        { titulo: 'Municipalidad', items: [inicio] },
    ];

    if (rol === 'rrhh' && municipalidadSlug) {
        secciones[0].items.push({
            title: 'Mi plan',
            href: miPlan(municipalidadSlug),
            icon: CreditCard,
        });
        secciones.push(
            {
                titulo: 'Procesos CAS',
                items: [
                    {
                        title: 'Convocatorias',
                        href: convocatorias(municipalidadSlug),
                        icon: FileText,
                    },
                ],
            },
            {
                titulo: 'Personal',
                items: [
                    {
                        title: 'Usuarios',
                        href: usuarios(municipalidadSlug),
                        icon: Users,
                    },
                ],
            },
            {
                titulo: 'Supervisión',
                items: [
                    {
                        title: 'Auditoría',
                        href: auditoria(municipalidadSlug),
                        icon: History,
                    },
                ],
            },
        );
    }

    return secciones;
}
