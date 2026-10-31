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
 * Un grupo por sección con su título; ítems de al menos 40 px de alto, texto de 15 px e
 * íconos de 18 px (prototipo v2). El activo lleva `aria-current="page"`.
 */
export function MenuPorSecciones({ secciones, esActual }: PropsDelMenu) {
    return secciones.map(({ titulo, items }) => (
        <SidebarGroup key={titulo} className="px-2 py-1">
            <SidebarGroupLabel className="h-auto px-3 pt-3 pb-1 text-[11.5px] font-semibold tracking-[0.06em] text-muted-foreground uppercase">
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
                                className="h-auto min-h-10 gap-2.5 px-3 py-2 text-[15px] group-data-[collapsible=icon]:min-h-8 data-[active=true]:font-semibold [&>svg]:size-[18px]"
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
