import { Head } from '@inertiajs/react';

type Company = { id: number; name: string; status: string };
type Subscription = { id: number; name: string; status: string; trial_ends_at: string | null; current_period_ends_at: string | null };

export default function Platform({ companies, subscriptions }: { companies: Company[]; subscriptions: Subscription[] }) {
    return (
        <div className="space-y-8 p-6">
            <Head title="Administración de plataforma" />
            <h1 className="text-2xl font-semibold">Administración de plataforma</h1>
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">Empresas</h2>
                {companies.length ? companies.map(company => (
                    <p key={company.id}>{company.name} · {company.status}</p>
                )) : <p>No hay empresas registradas.</p>}
            </section>
            <section className="space-y-3">
                <h2 className="text-lg font-semibold">Suscripciones</h2>
                {subscriptions.length ? subscriptions.map(subscription => (
                    <p key={subscription.id}>{subscription.name} · {subscription.status}</p>
                )) : <p>No hay suscripciones registradas.</p>}
            </section>
        </div>
    );
}
