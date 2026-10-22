import { Link, usePage } from '@inertiajs/react';
import { Building2, CreditCard, LayoutGrid } from 'lucide-react';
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
import { index as municipalidades } from '@/routes/admin/municipalidades';
import { index as planes } from '@/routes/admin/planes';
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
];

export function AppSidebar() {
    const { auth } = usePage().props;
    const items =
        auth.user.rol === 'super_admin'
            ? [...mainNavItems, ...navegacionSuperAdmin]
            : mainNavItems;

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
