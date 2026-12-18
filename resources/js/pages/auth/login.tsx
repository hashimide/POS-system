import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/hooks/use-translations';
import AuthLayout from '@/layouts/auth-layout';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { t } = useTranslations();
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout title={t('login_title', 'Sign in to your counter')} description={t('login_description')}>
            <Head title={t('login', 'Log in')} />

            {status && (
                <div className="bg-success-subtle text-success border-success/20 mb-4 rounded-md border px-3 py-2 text-center text-xs font-medium">
                    {status}
                </div>
            )}

            <form className="flex flex-col gap-4" onSubmit={submit}>
                <div className="grid gap-1.5">
                    <Label htmlFor="email" className="text-xs font-medium">
                        {t('email_address', 'Email address')}
                    </Label>
                    <Input
                        id="email"
                        type="email"
                        required
                        autoFocus
                        tabIndex={1}
                        autoComplete="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        placeholder="staff@shop.local"
                    />
                    <InputError message={errors.email} />
                </div>

                <div className="grid gap-1.5">
                    <div className="flex items-center">
                        <Label htmlFor="password" className="text-xs font-medium">
                            {t('password', 'Password')}
                        </Label>
                        {canResetPassword && (
                            <TextLink href={route('password.request')} className="ml-auto text-xs" tabIndex={5}>
                                {t('forgot_password', 'Forgot password?')}
                            </TextLink>
                        )}
                    </div>
                    <Input
                        id="password"
                        type="password"
                        required
                        tabIndex={2}
                        autoComplete="current-password"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        placeholder="••••••••"
                    />
                    <InputError message={errors.password} />
                </div>

                <div className="flex items-center gap-2 pt-0.5">
                    <Checkbox
                        id="remember"
                        name="remember"
                        checked={data.remember}
                        onCheckedChange={(checked) => setData('remember', checked === true)}
                        tabIndex={3}
                    />
                    <Label htmlFor="remember" className="text-muted-foreground cursor-pointer text-xs font-normal">
                        {t('remember_me', 'Keep me signed in')}
                    </Label>
                </div>

                <Button type="submit" className="mt-1 w-full" tabIndex={4} disabled={processing}>
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    {t('login', 'Log in')}
                </Button>
            </form>
        </AuthLayout>
    );
}
