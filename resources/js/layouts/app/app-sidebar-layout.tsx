import { AppContent } from '@/components/app-content';
import { AppShell, AvisoDeSuspension } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <AvisoDeSuspension className="mx-4 mt-4 w-auto md:mx-8" />
                {children}
            </AppContent>
        </AppShell>
    );
}
