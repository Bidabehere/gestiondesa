import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { logout } from '@/routes';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Verificar correo" />
            {status === 'verification-code-sent' && (
                <p role="status" className="text-center text-sm text-green-600">
                    Enviamos un código nuevo a tu correo.
                </p>
            )}
            <Form action="/email/verify" method="post" className="flex flex-col gap-4">
                {({ processing, errors }) => (
                    <>
                        <Label htmlFor="code">Código de seis dígitos</Label>
                        <Input id="code" name="code" inputMode="numeric" autoComplete="one-time-code" maxLength={6} required />
                        <InputError message={errors.code} />
                        <Button disabled={processing}>Verificar</Button>
                    </>
                )}
            </Form>
            <Form action="/email/verification-notification" method="post" className="flex flex-col gap-4">
                {({ processing, errors }) => (
                    <>
                        <InputError message={errors.code} />
                        <Button type="submit" variant="outline" disabled={processing}>Reenviar código</Button>
                    </>
                )}
            </Form>
            <TextLink href={logout()} as="button" className="text-center text-sm">
                Cerrar sesión
            </TextLink>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verificá tu correo',
    description: 'Ingresá el código de seis dígitos que enviamos a tu correo.',
};
