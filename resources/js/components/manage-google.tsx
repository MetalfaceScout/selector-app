import { CircleCheck } from 'lucide-react';
import GoogleButton from '@/components/google-button';
import Heading from '@/components/heading';
import { connect } from '@/routes/google';

export type Props = {
    googleConnected: boolean;
};

export default function ManageGoogle({ googleConnected }: Props) {
    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Google"
                description={
                    googleConnected
                        ? 'You can log in with your Google account'
                        : 'Connect a Google account to log in without a password'
                }
            />

            {googleConnected ? (
                <p className="flex items-center gap-2 text-sm font-medium">
                    <CircleCheck className="size-4 text-green-600 dark:text-green-400" />
                    Connected
                </p>
            ) : (
                <GoogleButton href={connect.url()} className="w-fit">
                    Connect Google
                </GoogleButton>
            )}
        </div>
    );
}
