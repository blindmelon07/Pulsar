import { router } from '@inertiajs/react';
import { Clock, LogIn, LogOut, MapPin } from 'lucide-react';
import { useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useGeolocation } from '@/hooks/use-geolocation';
import { inMethod as clockIn, out as clockOut } from '@/routes/time-clock';

type Today = {
    time_in: string | null;
    time_out: string | null;
    minutes_late: number;
    minutes_worked: number;
} | null;

function time(value: string | null): string {
    return value
        ? new Date(value).toLocaleTimeString('en-PH', {
              hour: 'numeric',
              minute: '2-digit',
          })
        : '—';
}

export default function TimeClock({
    employee,
    today,
    recent,
}: {
    employee: { code: string; name: string; shift: string } | null;
    today: Today;
    recent: {
        work_date: string;
        time_in: string | null;
        time_out: string | null;
        minutes_late: number;
        minutes_worked: number;
    }[];
}) {
    const { locate, locating } = useGeolocation();
    const [processing, setProcessing] = useState(false);
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), 1000);

        return () => clearInterval(timer);
    }, []);

    if (!employee) {
        return (
            <>
                <PageHeader title="Time clock" />
                <Card>
                    <EmptyState
                        icon={Clock}
                        title="Your login is not linked to an employee"
                        description="Ask HR to link your user account on your employee record."
                    />
                </Card>
            </>
        );
    }

    const clockedIn = Boolean(today?.time_in);
    const clockedOut = Boolean(today?.time_out);

    async function punch() {
        const point = await locate();
        const url = clockedIn ? clockOut.url() : clockIn.url();

        router.post(
            url,
            point
                ? { latitude: point.latitude, longitude: point.longitude }
                : {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <PageHeader
                title="Time clock"
                description={`${employee.name} · ${employee.code} · Shift ${employee.shift}`}
            />
            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-1">
                    <CardBody className="flex flex-col items-center gap-4 py-8 text-center">
                        <p className="text-sm text-slate-500">
                            {now.toLocaleDateString('en-PH', {
                                weekday: 'long',
                                month: 'long',
                                day: 'numeric',
                            })}
                        </p>
                        <p className="text-4xl font-semibold tracking-tight text-slate-900 tabular-nums">
                            {now.toLocaleTimeString('en-PH', {
                                hour: 'numeric',
                                minute: '2-digit',
                                second: '2-digit',
                            })}
                        </p>
                        <div className="grid w-full grid-cols-2 gap-3 text-sm">
                            <div className="rounded-lg bg-slate-50 p-3">
                                <p className="text-slate-500">In</p>
                                <p className="font-semibold tabular-nums">
                                    {time(today?.time_in ?? null)}
                                </p>
                            </div>
                            <div className="rounded-lg bg-slate-50 p-3">
                                <p className="text-slate-500">Out</p>
                                <p className="font-semibold tabular-nums">
                                    {time(today?.time_out ?? null)}
                                </p>
                            </div>
                        </div>
                        {(today?.minutes_late ?? 0) > 0 && (
                            <Badge tone="amber">
                                {today?.minutes_late} min late
                            </Badge>
                        )}
                        {clockedOut ? (
                            <p className="text-sm text-slate-500">
                                You are done for today.
                            </p>
                        ) : (
                            <Button
                                className="h-12 w-full text-base"
                                variant={clockedIn ? 'secondary' : 'primary'}
                                disabled={processing || locating}
                                onClick={punch}
                            >
                                {clockedIn ? <LogOut /> : <LogIn />}
                                {locating
                                    ? 'Getting location…'
                                    : clockedIn
                                      ? 'Clock out'
                                      : 'Clock in'}
                            </Button>
                        )}
                        <p className="flex items-center gap-1 text-xs text-slate-400">
                            <MapPin className="size-3" />
                            Your location is saved with each punch if you allow
                            it.
                        </p>
                    </CardBody>
                </Card>
                <Card className="lg:col-span-2">
                    <CardHeader title="Recent days" />
                    {recent.length === 0 ? (
                        <EmptyState icon={Clock} title="No attendance yet" />
                    ) : (
                        <Table>
                            <THead>
                                <tr>
                                    <TH>Date</TH>
                                    <TH>In</TH>
                                    <TH>Out</TH>
                                    <TH className="text-right">Late</TH>
                                    <TH className="text-right">Worked</TH>
                                </tr>
                            </THead>
                            <TBody>
                                {recent.map((day) => (
                                    <TR key={day.work_date}>
                                        <TD>{day.work_date}</TD>
                                        <TD className="tabular-nums">
                                            {day.time_in ?? '—'}
                                        </TD>
                                        <TD className="tabular-nums">
                                            {day.time_out ?? '—'}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {day.minutes_late
                                                ? `${day.minutes_late}m`
                                                : '—'}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {day.minutes_worked
                                                ? `${Math.floor(day.minutes_worked / 60)}h ${day.minutes_worked % 60}m`
                                                : '—'}
                                        </TD>
                                    </TR>
                                ))}
                            </TBody>
                        </Table>
                    )}
                </Card>
            </div>
        </>
    );
}
