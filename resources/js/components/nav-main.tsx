import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { SeccionDelMenu } from '@/lib/menu-lateral';
import type { NavItem } from '@/types';

type PropsDelMenu = {
    secciones: SeccionDelMenu[];
    esActual: (href: NavItem['href']) => boolean;
};

/**
 * Un grupo por sección con su título; ítems de al menos 44 px de alto, texto de 16 px e
 * íconos de 20 px (docs/design.md 1.3.0). El activo lleva `aria-current="page"`.
 */
export function MenuPorSecciones({ secciones, esActual }: PropsDelMenu) {
    return secciones.map(({ titulo, items }) => (
        <SidebarGroup key={titulo} className="px-2 py-1">
            <SidebarGroupLabel className="h-auto px-3 pt-3 pb-1 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                {titulo}
            </SidebarGroupLabel>
            <SidebarMenu className="gap-1">
                {items.map((item) => {
                    const actual = esActual(item.href);

                    return (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={actual}
                                tooltip={{ children: item.title }}
                                className="h-auto min-h-11 gap-3 px-3 py-2 text-menu group-data-[collapsible=icon]:min-h-8 data-[active=true]:font-semibold [&>svg]:size-5"
                            >
                                <Link
                                    href={item.href}
                                    prefetch
                                    aria-current={actual ? 'page' : undefined}
                                >
                                    {item.icon && <item.icon />}
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    ));
}

export function NavMain({ secciones }: { secciones: SeccionDelMenu[] }) {
    const { isCurrentUrl } = useCurrentUrl();

    return <MenuPorSecciones secciones={secciones} esActual={isCurrentUrl} />;
}
