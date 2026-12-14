import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';
import { usePage } from '@inertiajs/react';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { activeCompany } = usePage<{ activeCompany: { name: string; role: string } | null }>().props;
    const roles: Record<string, string> = { owner: 'Propietario', admin: 'Administrador', manager: 'Encargado', operator: 'Operador', viewer: 'Consulta' };
    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="ml-auto text-right text-sm">
                {activeCompany ? `${activeCompany.name} · ${roles[activeCompany.role] ?? activeCompany.role}` : 'Sin empresa activa'}
            </div>
        </header>
    );
}
