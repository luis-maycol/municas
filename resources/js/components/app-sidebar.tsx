import { Link, usePage } from '@inertiajs/react';
import {
    Building2,
    CreditCard,
    FilePen,
    Gauge,
    History,
    LayoutGrid,
    UserRound,
    UserX,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as auditoriaDePlataforma } from '@/routes/admin/auditoria';
import { index as correcciones } from '@/routes/admin/correcciones';
import { index as eliminaciones } from '@/routes/admin/eliminaciones';
import { index as metricas } from '@/routes/admin/metricas';
import { index as municipalidades } from '@/routes/admin/municipalidades';
import { index as planes } from '@/routes/admin/planes';
import { show as perfilDelPostulante } from '@/routes/postulante/perfil';
import { index as auditoria } from '@/routes/rrhh/auditoria';
import { index as usuarios } from '@/routes/rrhh/usuarios';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Inicio',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

const navegacionSuperAdmin: NavItem[] = [
    {
        title: 'Municipalidades',
        href: municipalidades(),
        icon: Building2,
    },
    {
        title: 'Planes',
        href: planes(),
        icon: CreditCard,
    },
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
        title: 'Métricas',
        href: metricas(),
        icon: Gauge,
    },
    {
        title: 'Auditoría',
        href: auditoriaDePlataforma(),
        icon: History,
    },
];

export function AppSidebar() {
    const { auth, municipalidadSlug } = usePage().props;
    let items = mainNavItems;

    if (auth.user.rol === 'super_admin') {
        items = [...mainNavItems, ...navegacionSuperAdmin];
    } else if (auth.user.rol === 'postulante') {
        items = [
            ...mainNavItems,
            {
                title: 'Mi perfil',
                href: perfilDelPostulante(),
                icon: UserRound,
            },
        ];
    } else if (auth.user.rol === 'rrhh' && municipalidadSlug) {
        items = [
            ...mainNavItems,
            {
                title: 'Usuarios',
                href: usuarios(municipalidadSlug),
                icon: Users,
            },
            {
                title: 'Auditoría',
                href: auditoria(municipalidadSlug),
                icon: History,
            },
        ];
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
