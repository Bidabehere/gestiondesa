import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';

type Company = { id: number; name: string; role: string; status: string };
const roles: Record<string, string> = {
    owner: 'Propietario', admin: 'Administrador', manager: 'Encargado', operator: 'Operador', viewer: 'Consulta',
};

export default function Dashboard({ companies, activeCompany, canManage, invitations }: {
    companies: Company[];
    activeCompany: Company | null;
    canManage: boolean;
    invitations: { id: number; name: string; role: string }[];
}) {
    return (
        <div className="flex flex-col gap-8 p-6">
            <Head title="Panel" />
            <div>
                <h1 className="text-2xl font-semibold">Panel</h1>
                <p className="mt-1 text-sm text-muted-foreground">Tu espacio de trabajo en Gestiondesa</p>
            </div>

            {invitations.length > 0 && (
                <section className="max-w-xl space-y-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Invitaciones pendientes</h2>
                    {invitations.map(invitation => (
                        <Form key={invitation.id} action={`/invitations/${invitation.id}/accept`} method="post" className="flex flex-wrap items-center gap-3">
                            {({ errors, processing }) => (
                                <>
                                    <span>{invitation.name} — {roles[invitation.role] ?? invitation.role}</span>
                                    <Button disabled={processing}>Aceptar invitación</Button>
                                    <InputError message={errors.invitation} />
                                </>
                            )}
                        </Form>
                    ))}
                </section>
            )}

            {companies.length > 1 && (
                <section className="space-y-3">
                    <h2 className="font-semibold">Cambiar de empresa</h2>
                    <div className="flex flex-wrap gap-2">
                        {companies.map(company => (
                            <Form key={company.id} action="/companies/select" method="post">
                                <input type="hidden" name="company_id" value={company.id} />
                                <Button variant={activeCompany?.id === company.id ? 'default' : 'outline'} type="submit">
                                    {company.name} — {roles[company.role] ?? company.role}
                                </Button>
                            </Form>
                        ))}
                    </div>
                </section>
            )}

            {activeCompany ? (
                <section className="max-w-xl space-y-4 rounded-xl border p-5">
                    <h2 className="text-xl font-semibold">{activeCompany.name}</h2>
                    <p>Rol en esta empresa: {roles[activeCompany.role] ?? activeCompany.role}</p>
                    <p className="text-sm text-muted-foreground">Estado: {activeCompany.status}</p>
                    {canManage ? (
                        <>
                        <Form action="/companies/active" method="patch" className="space-y-3">
                            {({ errors, processing }) => (
                                <>
                                    <Label htmlFor="company-name">Nombre de la empresa</Label>
                                    <Input id="company-name" name="name" defaultValue={activeCompany.name} key={activeCompany.id} required />
                                    <InputError message={errors.name} />
                                    <Button disabled={processing}>Guardar nombre</Button>
                                </>
                            )}
                        </Form>
                        <Form action="/companies/invitations" method="post" className="space-y-3 border-t pt-4">
                            {({ errors, processing, wasSuccessful }) => (
                                <>
                                    <h3 className="font-semibold">Invitar a una persona</h3>
                                    <Label htmlFor="invitation-email">Correo electrónico</Label>
                                    <Input id="invitation-email" name="email" type="email" required />
                                    <InputError message={errors.email} />
                                    <Label htmlFor="invitation-role">Rol</Label>
                                    <select id="invitation-role" name="role" defaultValue="viewer" className="w-full rounded-md border bg-background px-3 py-2">
                                        <option value="admin">Administrador</option>
                                        <option value="manager">Encargado</option>
                                        <option value="operator">Operador</option>
                                        <option value="viewer">Consulta</option>
                                    </select>
                                    <InputError message={errors.role} />
                                    <Button disabled={processing}>Enviar invitación</Button>
                                    {wasSuccessful && <p role="status" className="text-sm">Invitación enviada.</p>}
                                </>
                            )}
                        </Form>
                        </>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {['owner', 'admin'].includes(activeCompany.role)
                                ? 'La gestión estará disponible cuando la empresa y su suscripción estén activas.'
                                : activeCompany.role === 'viewer'
                                  ? 'Tenés acceso de consulta a esta empresa.'
                                  : 'Las tareas operativas y sucursales asignadas estarán disponibles próximamente.'}
                        </p>
                    )}
                </section>
            ) : companies.length > 0 ? (
                <p>Elegí una empresa para continuar.</p>
            ) : (
                <section className="max-w-xl space-y-4">
                    <h2 className="text-xl font-semibold">Te damos la bienvenida</h2>
                    <p>Creá una empresa para empezar o solicitá acceso a un responsable de una empresa existente.</p>
                    <Form action="/companies" method="post" className="space-y-3">
                        {({ errors, processing }) => (
                            <>
                                <Label htmlFor="name">Nombre de la empresa</Label>
                                <Input id="name" name="name" required maxLength={255} />
                                <InputError message={errors.name} />
                                <Button disabled={processing}>Crear una empresa</Button>
                            </>
                        )}
                    </Form>
                </section>
            )}
            <Link href="/settings/profile" className="text-sm underline">Ver mi perfil</Link>
        </div>
    );
}

Dashboard.layout = { breadcrumbs: [{ title: 'Panel', href: dashboard() }] };
