import { Form, Head } from '@inertiajs/react';
import { KeyRound, Trash2 } from 'lucide-react';
import {
    destroy,
    store,
} from '@/actions/App/Http/Controllers/Settings/AiCredentialController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type CredentialItem = {
    id: number;
    provider: string;
    provider_label: string;
    label: string;
    default_text_model: string | null;
    default_image_model: string | null;
    is_active: boolean;
};

type ProviderOption = {
    value: string;
    label: string;
};

type Props = {
    credentials: CredentialItem[];
    providers: ProviderOption[];
};

export default function AiProviders({ credentials, providers }: Props) {
    return (
        <>
            <Head title="AI Providers" />
            <div className="space-y-6">
                <Heading
                    title="AI Provider Keys"
                    description="Optionally store encrypted BYO OpenAI, Anthropic, or Gemini API keys for your workspace."
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Add BYO Provider Key</CardTitle>
                        <CardDescription>
                            Keys are encrypted at rest and loaded ephemerally
                            only during your account jobs.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...store.form()}
                            resetOnSuccess
                            className="space-y-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-4 md:grid-cols-2">
                                        <div className="space-y-1">
                                            <Label htmlFor="provider">
                                                Provider
                                            </Label>
                                            <select
                                                id="provider"
                                                name="provider"
                                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                            >
                                                {providers.map((provider) => (
                                                    <option
                                                        key={provider.value}
                                                        value={provider.value}
                                                    >
                                                        {provider.label}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={errors.provider}
                                            />
                                        </div>

                                        <div className="space-y-1">
                                            <Label htmlFor="label">Label</Label>
                                            <Input
                                                id="label"
                                                name="label"
                                                placeholder="Workspace OpenAI Key"
                                            />
                                            <InputError
                                                message={errors.label}
                                            />
                                        </div>
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="api_key">API Key</Label>
                                        <Input
                                            id="api_key"
                                            name="api_key"
                                            type="password"
                                            placeholder="sk-..."
                                        />
                                        <InputError message={errors.api_key} />
                                    </div>

                                    <Button type="submit" disabled={processing}>
                                        Save Key
                                    </Button>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <div className="space-y-3">
                    {credentials.map((credential) => (
                        <Card key={credential.id}>
                            <CardContent className="flex items-center justify-between py-4">
                                <div className="flex items-center gap-3">
                                    <KeyRound className="h-4 w-4 text-muted-foreground" />
                                    <div>
                                        <div className="font-medium">
                                            {credential.label}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {credential.provider_label}
                                        </div>
                                    </div>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Badge
                                        variant={
                                            credential.is_active
                                                ? 'default'
                                                : 'secondary'
                                        }
                                    >
                                        {credential.is_active
                                            ? 'Active'
                                            : 'Inactive'}
                                    </Badge>
                                    <Form {...destroy.form(credential.id)}>
                                        <Button
                                            type="submit"
                                            variant="ghost"
                                            size="sm"
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </Form>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </div>
        </>
    );
}
