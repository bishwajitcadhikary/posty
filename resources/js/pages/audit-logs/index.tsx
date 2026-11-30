import { Head, InfiniteScroll } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { index as auditLogsIndex } from '@/routes/audit-logs';

type ActivityItem = {
    id: number;
    log_name: string | null;
    description: string;
    subject_type: string | null;
    subject_id: number | null;
    created_at: string | null;
};

type Props = {
    activities: {
        data: ActivityItem[];
    };
};

export default function AuditLogsIndex({ activities }: Props) {
    return (
        <>
            <Head title="Audit Log" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Audit Log"
                    description="Immutable tenant-scoped trail of OAuth refreshes, Telegram commands, AI usage, and publishing actions."
                />

                {activities.data.length === 0 ? (
                    <Card>
                        <CardContent className="py-10 text-center text-sm text-muted-foreground">
                            No activity recorded yet.
                        </CardContent>
                    </Card>
                ) : (
                    <InfiniteScroll data="activities" className="space-y-3">
                        {activities.data.map((item) => (
                            <Card key={item.id}>
                                <CardContent className="flex items-center justify-between gap-4 py-3 text-sm">
                                    <div>
                                        <div className="font-medium">
                                            {item.description}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {item.subject_type
                                                ? `${item.subject_type} #${item.subject_id}`
                                                : 'System'}
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {item.log_name && (
                                            <Badge variant="outline">
                                                {item.log_name}
                                            </Badge>
                                        )}
                                        <span className="text-xs text-muted-foreground">
                                            {item.created_at ?? ''}
                                        </span>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </InfiniteScroll>
                )}
            </div>
        </>
    );
}

AuditLogsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Audit Log',
            href: auditLogsIndex(),
        },
    ],
};
