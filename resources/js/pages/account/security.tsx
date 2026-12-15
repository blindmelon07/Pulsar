import { useForm, usePage } from "@inertiajs/react";
import {
    Copy,
    Download,
    KeyRound,
    ShieldCheck,
    Smartphone,
} from "lucide-react";
import type { FormEvent } from "react";
import { useState } from "react";
import { PageHeader } from "@/components/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardBody, CardHeader } from "@/components/ui/card";
import { Field } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { formatDateTime } from "@/lib/format";

type Props = {
    enabled: boolean;
    enabledAt: string | null;
    setup: { secret: string; uri: string } | null;
    recoveryCodesLeft: number;
    urls: {
        password: string;
        enable: string;
        confirm: string;
        disable: string;
        recoveryCodes: string;
    };
};

function RecoveryCodes({ codes }: { codes: string[] }) {
    const [copied, setCopied] = useState(false);
    const text = codes.join("\n");

    function copy() {
        void navigator.clipboard?.writeText(text).then(() => setCopied(true));
    }

    return (
        <div className="rounded-lg border border-amber-200 bg-amber-50 p-4">
            <p className="text-sm font-medium text-amber-900">
                Save these recovery codes now. They will not be shown again.
            </p>
            <p className="mt-1 text-sm text-amber-800">
                Each one signs you in once if you lose your phone. Keep them
                somewhere safe, away from your phone.
            </p>
            <ul className="my-3 grid grid-cols-2 gap-2 font-mono text-sm text-slate-900">
                {codes.map((code) => (
                    <li key={code} className="rounded bg-white px-2 py-1">
                        {code}
                    </li>
                ))}
            </ul>
            <div className="flex gap-2">
                <Button size="sm" variant="outline" onClick={copy}>
                    <Copy />
                    {copied ? "Copied" : "Copy"}
                </Button>
                <a
                    href={`data:text/plain;charset=utf-8,${encodeURIComponent(text)}`}
                    download="pulsar-recovery-codes.txt"
                    className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    <Download className="size-4" />
                    Download
                </a>
            </div>
        </div>
    );
}

/**
 * Asks for the current password, then sends it to `url` with `method`.
 */
function PasswordAction({
    url,
    method,
    label,
    variant = "primary",
    onCancel,
}: {
    url: string;
    method: "post" | "delete";
    label: string;
    variant?: "primary" | "danger";
    onCancel?: () => void;
}) {
    const form = useForm({ password: "" });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(method, url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <form onSubmit={submit} className="flex flex-col gap-3 sm:max-w-sm">
            <Field
                label="Your current password"
                htmlFor={`password-${label}`}
                error={form.errors.password}
            >
                <Input
                    id={`password-${label}`}
                    type="password"
                    autoComplete="current-password"
                    autoFocus
                    value={form.data.password}
                    onChange={(e) => form.setData("password", e.target.value)}
                />
            </Field>
            <div className="flex gap-2">
                <Button
                    type="submit"
                    variant={variant}
                    disabled={form.processing || form.data.password === ""}
                >
                    {label}
                </Button>
                {onCancel && (
                    <Button variant="outline" onClick={onCancel}>
                        Cancel
                    </Button>
                )}
            </div>
        </form>
    );
}

function ChangePassword({ url }: { url: string }) {
    const form = useForm({
        current_password: "",
        password: "",
        password_confirmation: "",
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.put(url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onError: () =>
                form.reset(
                    "current_password",
                    "password",
                    "password_confirmation",
                ),
        });
    }

    return (
        <Card className="max-w-3xl">
            <CardHeader
                title="Password"
                description="Use a long password you do not use anywhere else. Other devices that stayed signed in with “Remember me” will be signed out."
            />
            <CardBody>
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4 sm:max-w-sm"
                >
                    <Field
                        label="Current password"
                        htmlFor="current_password"
                        error={form.errors.current_password}
                    >
                        <Input
                            id="current_password"
                            type="password"
                            autoComplete="current-password"
                            value={form.data.current_password}
                            onChange={(e) =>
                                form.setData("current_password", e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="New password"
                        htmlFor="new_password"
                        error={form.errors.password}
                    >
                        <Input
                            id="new_password"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(e) =>
                                form.setData("password", e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Confirm new password"
                        htmlFor="new_password_confirmation"
                        error={form.errors.password_confirmation}
                    >
                        <Input
                            id="new_password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password_confirmation}
                            onChange={(e) =>
                                form.setData(
                                    "password_confirmation",
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <div>
                        <Button
                            type="submit"
                            disabled={
                                form.processing ||
                                form.data.current_password === "" ||
                                form.data.password === ""
                            }
                        >
                            <KeyRound />
                            Change password
                        </Button>
                    </div>
                </form>
            </CardBody>
        </Card>
    );
}

export default function Security({
    enabled,
    enabledAt,
    setup,
    recoveryCodesLeft,
    urls,
}: Props) {
    const { flash } = usePage();
    const recoveryCodes = flash.recoveryCodes;
    const [action, setAction] = useState<"enable" | "disable" | "codes" | null>(
        null,
    );
    const confirmForm = useForm({ code: "" });

    function confirm(event: FormEvent) {
        event.preventDefault();
        confirmForm.post(urls.confirm, {
            preserveScroll: true,
            onSuccess: () => {
                confirmForm.reset();
                setAction(null);
            },
        });
    }

    return (
        <>
            <PageHeader
                title="Security"
                description="Your password and two-factor sign-in."
            />

            <div className="flex flex-col gap-6">
                <ChangePassword url={urls.password} />

                <Card className="max-w-3xl">
                    <CardHeader
                        title="Two-factor sign-in"
                        description="After your password, you also enter a 6-digit code from an authenticator app such as Google Authenticator, Microsoft Authenticator or Authy."
                        actions={
                            enabled ? (
                                <Badge tone="green">On</Badge>
                            ) : (
                                <Badge tone="gray">Off</Badge>
                            )
                        }
                    />
                    <CardBody className="flex flex-col gap-5">
                        {recoveryCodes && recoveryCodes.length > 0 && (
                            <RecoveryCodes codes={recoveryCodes} />
                        )}

                        {enabled && (
                            <>
                                <div className="flex items-start gap-3 text-sm text-slate-600">
                                    <ShieldCheck className="mt-0.5 size-5 shrink-0 text-emerald-600" />
                                    <p>
                                        On since {formatDateTime(enabledAt)}.{" "}
                                        {recoveryCodesLeft} recovery{" "}
                                        {recoveryCodesLeft === 1
                                            ? "code"
                                            : "codes"}{" "}
                                        left.
                                        {recoveryCodesLeft <= 2 &&
                                            " Make new ones soon."}
                                    </p>
                                </div>
                                {action === null && (
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            variant="outline"
                                            onClick={() => setAction("codes")}
                                        >
                                            New recovery codes
                                        </Button>
                                        <Button
                                            variant="outline"
                                            onClick={() => setAction("disable")}
                                        >
                                            Turn off
                                        </Button>
                                    </div>
                                )}
                                {action === "codes" && (
                                    <PasswordAction
                                        url={urls.recoveryCodes}
                                        method="post"
                                        label="Make new codes"
                                        onCancel={() => setAction(null)}
                                    />
                                )}
                                {action === "disable" && (
                                    <PasswordAction
                                        url={urls.disable}
                                        method="delete"
                                        label="Turn off two-factor sign-in"
                                        variant="danger"
                                        onCancel={() => setAction(null)}
                                    />
                                )}
                            </>
                        )}

                        {!enabled && setup && (
                            <div className="flex flex-col gap-4">
                                <ol className="flex flex-col gap-3 text-sm text-slate-700">
                                    <li>
                                        <span className="font-medium">1.</span>{" "}
                                        In your authenticator app, add an
                                        account and choose{" "}
                                        <strong>Enter a setup key</strong>. Use
                                        this key (time-based):
                                        <p className="mt-2 rounded-lg bg-slate-100 px-3 py-2 font-mono text-base tracking-wider break-all text-slate-900 select-all">
                                            {setup.secret}
                                        </p>
                                        <a
                                            href={setup.uri}
                                            className="mt-2 inline-flex items-center gap-1.5 text-primary hover:underline"
                                        >
                                            <Smartphone className="size-4" />
                                            On this phone? Open in your
                                            authenticator app
                                        </a>
                                    </li>
                                    <li>
                                        <span className="font-medium">2.</span>{" "}
                                        Enter the 6-digit code the app shows.
                                    </li>
                                </ol>
                                <form
                                    onSubmit={confirm}
                                    className="flex flex-col gap-3 sm:max-w-xs"
                                >
                                    <Field
                                        label="Code"
                                        htmlFor="code"
                                        error={confirmForm.errors.code}
                                    >
                                        <Input
                                            id="code"
                                            inputMode="numeric"
                                            autoComplete="one-time-code"
                                            maxLength={7}
                                            className="font-mono tracking-widest"
                                            value={confirmForm.data.code}
                                            onChange={(e) =>
                                                confirmForm.setData(
                                                    "code",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Button
                                        type="submit"
                                        disabled={
                                            confirmForm.processing ||
                                            confirmForm.data.code.length < 6
                                        }
                                    >
                                        Turn on
                                    </Button>
                                </form>
                            </div>
                        )}

                        {!enabled && !setup && (
                            <>
                                {action === "enable" ? (
                                    <PasswordAction
                                        url={urls.enable}
                                        method="post"
                                        label="Continue"
                                        onCancel={() => setAction(null)}
                                    />
                                ) : (
                                    <div>
                                        <Button
                                            onClick={() => setAction("enable")}
                                        >
                                            <ShieldCheck />
                                            Set up two-factor sign-in
                                        </Button>
                                    </div>
                                )}
                            </>
                        )}
                    </CardBody>
                </Card>
            </div>
        </>
    );
}
