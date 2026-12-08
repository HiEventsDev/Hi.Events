import {ActionIcon, Badge, Button, Container, Group, NumberInput, Select, Stack, Switch, Table, Text, TextInput, Title, Tooltip} from "@mantine/core";
import {t} from "@lingui/macro";
import {IconEdit, IconPlus, IconTrash} from "@tabler/icons-react";
import {useState} from "react";
import {useForm} from "@mantine/form";
import {useGetAdminEventCategories} from "../../../../queries/useGetEventCategories";
import {useCreateEventCategory, useDeleteEventCategory, useUpdateEventCategory} from "../../../../mutations/useEventCategoryMutations";
import {AdminEventCategory, EventCategoryTerminology} from "../../../../api/event-category.client";
import {Modal, ModalFooter} from "../../../common/Modal";
import {showError, showSuccess} from "../../../../utilites/notifications";
import {useFormErrorResponseHandler} from "../../../../hooks/useFormErrorResponseHandler";

const FALLBACK_KEY = 'OTHER';

const terminologyOptions = () => [
    {value: 'TICKETS', label: t`Tickets`},
    {value: 'CLASSES', label: t`Classes`},
    {value: 'REGISTRATIONS', label: t`Registrations`},
    {value: 'BOOKINGS', label: t`Bookings`},
    {value: 'PASSES', label: t`Passes`},
];

interface FormValues {
    key: string;
    name: string;
    emoji: string;
    terminology: EventCategoryTerminology;
    sort_order: number | '';
    is_active: boolean;
}

const CategoryFormModal = ({category, onClose}: { category?: AdminEventCategory, onClose: () => void }) => {
    const createMutation = useCreateEventCategory();
    const updateMutation = useUpdateEventCategory();
    const errorHandler = useFormErrorResponseHandler();
    const isEditing = !!category;

    const form = useForm<FormValues>({
        initialValues: {
            key: category?.key ?? '',
            name: category?.name ?? '',
            emoji: category?.emoji ?? '',
            terminology: category?.terminology ?? 'TICKETS',
            sort_order: category?.sort_order ?? '',
            is_active: category?.is_active ?? true,
        },
    });

    const handleSubmit = (values: FormValues) => {
        const payload = {
            ...(isEditing ? {} : {key: values.key.trim().toUpperCase()}),
            name: values.name,
            emoji: values.emoji || null,
            terminology: values.terminology,
            sort_order: values.sort_order === '' ? null : values.sort_order,
            is_active: values.is_active,
        };
        const callbacks = {
            onSuccess: () => {
                showSuccess(isEditing ? t`Category updated` : t`Category created`);
                onClose();
            },
            onError: (error: any) => errorHandler(form, error),
        };

        if (isEditing) {
            updateMutation.mutate({id: category.id, data: payload}, callbacks);
        } else {
            createMutation.mutate(payload, callbacks);
        }
    };

    return (
        <Modal heading={isEditing ? t`Edit Category` : t`Create Category`} onClose={onClose} opened>
            <form onSubmit={form.onSubmit(handleSubmit)}>
                <Stack gap="md">
                    <TextInput
                        label={t`Key`}
                        description={t`Unique identifier (A-Z, 0-9, _). Cannot be changed later.`}
                        placeholder="CONCERT"
                        disabled={isEditing}
                        required
                        {...form.getInputProps('key')}
                    />
                    <TextInput label={t`Name`} required {...form.getInputProps('name')}/>
                    <TextInput label={t`Emoji`} placeholder="🎵" {...form.getInputProps('emoji')}/>
                    <Select
                        label={t`Wording`}
                        description={t`Controls the default wording (tickets, classes, registrations...) for events in this category.`}
                        data={terminologyOptions()}
                        allowDeselect={false}
                        {...form.getInputProps('terminology')}
                    />
                    <NumberInput label={t`Sort order`} min={0} {...form.getInputProps('sort_order')}/>
                    <Switch
                        label={t`Active`}
                        description={t`Inactive categories are hidden from event forms.`}
                        disabled={category?.key === FALLBACK_KEY}
                        {...form.getInputProps('is_active', {type: 'checkbox'})}
                    />
                    <ModalFooter>
                        <Button variant="default" onClick={onClose}>{t`Cancel`}</Button>
                        <Button type="submit" loading={createMutation.isPending || updateMutation.isPending}>
                            {isEditing ? t`Save Changes` : t`Create Category`}
                        </Button>
                    </ModalFooter>
                </Stack>
            </form>
        </Modal>
    );
};

const EventCategories = () => {
    const {data, isLoading} = useGetAdminEventCategories();
    const deleteMutation = useDeleteEventCategory();
    const [editing, setEditing] = useState<AdminEventCategory | undefined>();
    const [creating, setCreating] = useState(false);
    const categories = data?.data ?? [];

    const handleDelete = (category: AdminEventCategory) => {
        if (!confirm(t`Delete category "${category.name}"?`)) {
            return;
        }
        deleteMutation.mutate(category.id, {
            onSuccess: () => showSuccess(t`Category deleted`),
            onError: (error: any) => showError(error?.response?.data?.message ?? t`Failed to delete category`),
        });
    };

    return (
        <Container size="lg" py="md">
            <Group justify="space-between" mb="md">
                <Title order={2}>{t`Event Categories`}</Title>
                <Button leftSection={<IconPlus size={16}/>} onClick={() => setCreating(true)}>
                    {t`Add Category`}
                </Button>
            </Group>

            <Table highlightOnHover>
                <Table.Thead>
                    <Table.Tr>
                        <Table.Th>{t`Category`}</Table.Th>
                        <Table.Th>{t`Key`}</Table.Th>
                        <Table.Th>{t`Wording`}</Table.Th>
                        <Table.Th>{t`Status`}</Table.Th>
                        <Table.Th/>
                    </Table.Tr>
                </Table.Thead>
                <Table.Tbody>
                    {categories.map((category) => (
                        <Table.Tr key={category.id}>
                            <Table.Td>{category.emoji} {category.name}</Table.Td>
                            <Table.Td><Text size="sm" c="dimmed">{category.key}</Text></Table.Td>
                            <Table.Td>{terminologyOptions().find(o => o.value === category.terminology)?.label}</Table.Td>
                            <Table.Td>
                                <Badge color={category.is_active ? 'green' : 'gray'} variant="light">
                                    {category.is_active ? t`Active` : t`Inactive`}
                                </Badge>
                            </Table.Td>
                            <Table.Td>
                                <Group gap="xs" justify="flex-end" wrap="nowrap">
                                    <Tooltip label={t`Edit`}>
                                        <ActionIcon variant="subtle" aria-label={t`Edit`} onClick={() => setEditing(category)}>
                                            <IconEdit size={16}/>
                                        </ActionIcon>
                                    </Tooltip>
                                    {category.key !== FALLBACK_KEY && (
                                        <Tooltip label={t`Delete`}>
                                            <ActionIcon variant="subtle" color="red" aria-label={t`Delete`} onClick={() => handleDelete(category)}>
                                                <IconTrash size={16}/>
                                            </ActionIcon>
                                        </Tooltip>
                                    )}
                                </Group>
                            </Table.Td>
                        </Table.Tr>
                    ))}
                    {!isLoading && categories.length === 0 && (
                        <Table.Tr><Table.Td colSpan={5}><Text c="dimmed" ta="center">{t`No categories yet`}</Text></Table.Td></Table.Tr>
                    )}
                </Table.Tbody>
            </Table>

            {creating && <CategoryFormModal onClose={() => setCreating(false)}/>}
            {editing && <CategoryFormModal category={editing} onClose={() => setEditing(undefined)}/>}
        </Container>
    );
};

export default EventCategories;
