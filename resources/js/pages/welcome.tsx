import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { login, register, selector } from '@/routes';
import { store as startGuestSession } from '@/routes/guest';

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Welcome" />
            <div className="flex min-h-screen flex-col items-center justify-center gap-8 bg-background p-6">
                <div className="text-center">
                    <h1 className="text-3xl font-semibold">Team Selector</h1>
                    <p className="mt-2 text-muted-foreground">
                        Build balanced Space Marines 5 teams.
                    </p>
                </div>
                <div className="flex flex-col gap-3 sm:flex-row">
                    {auth.user ? (
                        <Button asChild>
                            <Link href={selector()}>Enter Selector</Link>
                        </Button>
                    ) : (
                        <>
                            <Button asChild>
                                <Link href={login()}>Log in</Link>
                            </Button>
                            <Button asChild variant="secondary">
                                <Link href={startGuestSession()} as="button">
                                    Continue as Guest
                                </Link>
                            </Button>
                            <Button asChild variant="ghost">
                                <Link href={register()}>Register</Link>
                            </Button>
                        </>
                    )}
                </div>
            </div>
        </>
    );
}
