import { Form, Head } from '@inertiajs/react';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import GoogleButton from '@/components/google-button';
import InputError from '@/components/input-error';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import TextSeparator from '@/components/text-separator';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { confirm } from '@/routes/google';
import { store } from '@/routes/password/confirm';

type Props = {
    hasPassword: boolean;
    googleConnected: boolean;
};

const passkeyRoutes = { options: confirmOptions(), submit: confirmStore() };

export default function ConfirmPassword({
    hasPassword,
    googleConnected,
}: Props) {
    return (
        <>
            <Head title="Confirm it's you" />

            {googleConnected ? (
                <div className="grid gap-3">
                    <GoogleButton href={confirm.url()}>
                        Confirm with Google
                    </GoogleButton>
                    <PasskeyVerify
                        routes={passkeyRoutes}
                        label="Confirm with passkey"
                        loadingLabel="Confirming..."
                        separator={null}
                    />
                </div>
            ) : (
                <PasskeyVerify
                    routes={passkeyRoutes}
                    label="Confirm with passkey"
                    loadingLabel="Confirming..."
                    separator="Or confirm with password"
                />
            )}

            {googleConnected && hasPassword && (
                <TextSeparator>Or confirm with password</TextSeparator>
            )}

            {hasPassword && (
                <Form {...store.form()} resetOnSuccess={['password']}>
                    {({ processing, errors }) => (
                        <div className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    placeholder="Password"
                                    autoComplete="current-password"
                                    autoFocus={!googleConnected}
                                />

                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center">
                                <Button
                                    className="w-full"
                                    disabled={processing}
                                    data-test="confirm-password-button"
                                >
                                    {processing && <Spinner />}
                                    Confirm password
                                </Button>
                            </div>
                        </div>
                    )}
                </Form>
            )}
        </>
    );
}

ConfirmPassword.layout = {
    title: "Confirm it's you",
    description:
        "This is a secure area of the application. Confirm it's you before continuing.",
};
