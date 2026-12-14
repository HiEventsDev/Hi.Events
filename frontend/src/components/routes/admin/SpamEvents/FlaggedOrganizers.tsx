import {ActionIcon, Group, Stack, Text, Title, Tooltip, VisuallyHidden} from "@mantine/core";
import {t} from "@lingui/macro";
import {IconCheck, IconUser} from "@tabler/icons-react";
import {useMemo, useState} from "react";
import {Link} from "react-router";
import {useGetAdminSpamOrganizers} from "../../../../queries/useGetAdminSpamOrganizers";
import {useApproveSpamOrganizer} from "../../../../mutations/useApproveSpamOrganizer";
import {AdminSpamOrganizer} from "../../../../api/admin.client";
import {relativeDate} from "../../../../utilites/dates";
import {confirmationDialog} from "../../../../utilites/confirmationDialog";
import {showError, showSuccess} from "../../../../utilites/notifications";
import {IdParam} from "../../../../types";
import {TanStackTable, TanStackTableColumn} from "../../../common/TanStackTable";
import {CellText, EmptyCell} from "../../../common/TanStackTable/cells.tsx";
import {StatusBadge} from "../../../common/StatusBadge";
import {TableCard, TableCardFooter, TableCardSkeleton} from "../../../common/TableCard";
import tableStyles from "../../../../styles/admin-table.module.scss";

export const FlaggedOrganizers = () => {
    const [page, setPage] = useState(1);
    const {data, isLoading} = useGetAdminSpamOrganizers({page, per_page: 20});
    const approveMutation = useApproveSpamOrganizer();
    const approvingOrganizerId = approveMutation.isPending ? approveMutation.variables : null;

    const handleApprove = (organizerId: IdParam) => {
        confirmationDialog(t`Are you sure this organizer page is not spam? It will be published immediately.`, () => {
            approveMutation.mutate(organizerId, {
                onSuccess: () => showSuccess(t`Organizer page approved and published`),
                onError: () => showError(t`Failed to approve organizer page`),
            });
        });
    };

    const columns = useMemo<TanStackTableColumn<AdminSpamOrganizer>[]>(() => [
        {
            id: 'organizer',
            header: t`Organizer`,
            meta: {sticky: 'left'},
            cell: ({row: {original: flagged}}) => (
                <CellText strong title={flagged.organizer_name ?? ''}>{flagged.organizer_name}</CellText>
            ),
        },
        {
            id: 'account',
            header: t`Account`,
            cell: ({row: {original: flagged}}) => {
                const account = flagged.account_email || flagged.account_name;

                return account
                    ? <CellText muted maxWidth={220} title={account}>{account}</CellText>
                    : <EmptyCell/>;
            },
        },
        {
            id: 'reasons',
            header: t`Reasons`,
            cell: ({row: {original: flagged}}) => {
                const reasons = (flagged.verdict?.reasons ?? []).join('; ');

                return reasons
                    ? <CellText maxWidth={420} title={reasons}>{reasons}</CellText>
                    : <EmptyCell/>;
            },
        },
        {
            id: 'confidence',
            header: t`Confidence`,
            cell: ({row: {original: flagged}}) => (
                <StatusBadge tone="waiting">{`${Math.round((flagged.verdict?.confidence || 0) * 100)}%`}</StatusBadge>
            ),
        },
        {
            id: 'checked',
            header: t`Checked`,
            cell: ({row: {original: flagged}}) => (
                <span title={flagged.checked_at}>{relativeDate(flagged.checked_at)}</span>
            ),
        },
        {
            id: 'actions',
            header: () => <VisuallyHidden>{t`Actions`}</VisuallyHidden>,
            meta: {sticky: 'right'},
            cell: ({row: {original: flagged}}) => (
                <Group gap={4} wrap="nowrap" justify="flex-end">
                    <Tooltip label={t`Approve - Not Spam`}>
                        <ActionIcon
                            variant="subtle"
                            color="green"
                            aria-label={t`Approve - Not Spam`}
                            data-testid="approve-spam-organizer-button"
                            onClick={() => handleApprove(flagged.organizer_id)}
                            loading={approvingOrganizerId === flagged.organizer_id}
                            disabled={approveMutation.isPending && approvingOrganizerId !== flagged.organizer_id}
                        >
                            <IconCheck size={18}/>
                        </ActionIcon>
                    </Tooltip>
                    <Tooltip label={t`Open account`}>
                        <ActionIcon
                            variant="subtle"
                            color="gray"
                            aria-label={t`Open account`}
                            component={Link}
                            to={`/admin/accounts/${flagged.account_id}`}
                        >
                            <IconUser size={18}/>
                        </ActionIcon>
                    </Tooltip>
                </Group>
            ),
        },
    ], [approvingOrganizerId, approveMutation.isPending]);

    const total = data?.meta?.total || 0;

    return (
        <Stack gap="lg">
            <div>
                <Title order={2}>{t`Flagged organizer pages`}</Title>
                <Text c="dimmed" size="sm">
                    {t`Organizer pages unpublished by the automated check. Approve one to publish it again, or open the account to suspend it.`}
                </Text>
            </div>

            <TableCard>
                {isLoading && <TableCardSkeleton/>}

                {!isLoading && total === 0 && (
                    <div className={tableStyles.emptyState}>
                        <Text c="dimmed" size="lg">{t`No flagged organizer pages awaiting review`}</Text>
                    </div>
                )}

                {!isLoading && total > 0 && (
                    <TanStackTable data={data?.data ?? []} columns={columns} noCard/>
                )}

                <TableCardFooter pagination={data?.meta} page={page} onPageChange={setPage}/>
            </TableCard>
        </Stack>
    );
};
