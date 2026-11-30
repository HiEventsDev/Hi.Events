import {useState} from 'react';
import {CreateButton} from "../CreateButton";
import {WriteAccess} from "../WriteAccess";
import {ActionIcon, Badge, Button, Group, LoadingOverlay, Modal, Stack, Text} from '@mantine/core';
import {IconBrandStripe, IconEdit, IconMail, IconPlus, IconTrash} from '@tabler/icons-react';
import {Callout} from '../Callout';
import {t, Trans} from '@lingui/macro';
import {useDisclosure} from '@mantine/hooks';
import {EmailTemplateEditor} from '../EmailTemplateEditor';
import {confirmationDialog} from '../../../utilites/confirmationDialog';
import {showSuccess, showError} from '../../../utilites/notifications';
import {useFormErrorResponseHandler} from '../../../hooks/useFormErrorResponseHandler';
import {
    CreateEmailTemplateRequest,
    EmailTemplate,
    EmailTemplateType,
    EventType,
    UpdateEmailTemplateRequest,
    DefaultEmailTemplate
} from '../../../types';
import {SettingsBlock, SettingsSection} from '../SettingsPage';
import classes from './EmailTemplateSettings.module.scss';
import {useGetAccount} from '../../../queries/useGetAccount';
import {NavLink} from 'react-router';
import {useGetEvent} from '../../../queries/useGetEvent';

interface EmailTemplateSettingsBaseProps {
    contextId: string | number;
    contextType: 'event' | 'organizer';
    sectionTitle?: string;
    
    templates: EmailTemplate[];
    defaultTemplates?: Record<EmailTemplateType, DefaultEmailTemplate>;
    isLoading: boolean;
    
    createMutation: {
        mutate: (params: any, options?: any) => void;
        isPending: boolean;
    };
    updateMutation: {
        mutate: (params: any, options?: any) => void;
        isPending: boolean;
    };
    deleteMutation: {
        mutate: (params: any, options?: any) => void;
        isPending: boolean;
    };
    previewMutation: {
        mutate: (params: any) => void;
        isPending: boolean;
        data?: any;
    };
    
    onCreateTemplate?: (type: EmailTemplateType) => void;
    onSaveSuccess?: () => void;
    onDeleteSuccess?: () => void;
    onError?: (error: any, message: string) => void;
    eventType?: EventType;
}

export const EmailTemplateSettingsBase = ({
    contextId,
    contextType,
    sectionTitle,
    templates,
    defaultTemplates,
    isLoading,
    createMutation,
    updateMutation,
    deleteMutation,
    previewMutation,
    onCreateTemplate,
    onSaveSuccess,
    onDeleteSuccess,
    onError,
    eventType
}: EmailTemplateSettingsBaseProps) => {
    const [editorOpened, {open: openEditor, close: closeEditor}] = useDisclosure(false);
    const [editingTemplate, setEditingTemplate] = useState<EmailTemplate | null>(null);
    const [editingType, setEditingType] = useState<EmailTemplateType>('order_confirmation');
    const handleFormError = useFormErrorResponseHandler();
    const {data: account, isFetched: isAccountFetched} = useGetAccount();
    const eventQuery = useGetEvent(contextType === 'event' ? contextId : undefined);
    const stripeOrganizerId = contextType === 'organizer'
        ? contextId
        : eventQuery.data?.organizer_id;
    const isAccountVerified = isAccountFetched && account?.is_account_email_confirmed;
    const accountRequiresManualVerification = isAccountFetched && account?.requires_manual_verification;
    const isModifyDisabled = !isAccountVerified || accountRequiresManualVerification;

    const organizerOrderNotificationTemplate = templates.find(t => t.template_type === 'organizer_order_notification');
    const orderConfirmationTemplate = templates.find(t => t.template_type === 'order_confirmation');
    const attendeeTicketTemplate = templates.find(t => t.template_type === 'attendee_ticket');
    const occurrenceCancellationTemplate = templates.find(t => t.template_type === 'occurrence_cancellation');

    const handleCreateTemplate = (type: EmailTemplateType) => {
        setEditingTemplate(null);
        setEditingType(type);
        onCreateTemplate?.(type);
        openEditor();
    };

    const handleEditTemplate = (template: EmailTemplate) => {
        setEditingTemplate(template);
        setEditingType(template.template_type);
        openEditor();
    };

    const handleDeleteTemplate = (template: EmailTemplate) => {
        const fallbackMessage = contextType === 'event' 
            ? t`Are you sure you want to delete this template? This action cannot be undone and emails will fall back to the organizer or default template.`
            : t`Are you sure you want to delete this template? This action cannot be undone and emails will fall back to the default template.`;
            
        confirmationDialog(
            fallbackMessage,
            () => {
                const params = contextType === 'event'
                    ? {eventId: contextId, templateId: template.id}
                    : {organizerId: contextId, templateId: template.id};
                    
                deleteMutation.mutate(params, {
                    onSuccess: () => {
                        showSuccess(t`Template deleted successfully`);
                        onDeleteSuccess?.();
                    },
                    onError: (error: any) => {
                        showError(t`Failed to delete template`);
                        onError?.(error, t`Failed to delete template`);
                    },
                });
            },
            { confirm: t`Delete Template`, cancel: t`Cancel` }
        );
    };

    const handleSaveTemplate = (data: CreateEmailTemplateRequest | UpdateEmailTemplateRequest, editorForm?: any) => {
        if (editingTemplate) {
            const params = contextType === 'event'
                ? {eventId: contextId, templateId: editingTemplate.id, templateData: data as UpdateEmailTemplateRequest}
                : {organizerId: contextId, templateId: editingTemplate.id, templateData: data as UpdateEmailTemplateRequest};
                
            updateMutation.mutate(params, {
                onSuccess: () => {
                    showSuccess(t`Template saved successfully`);
                    closeEditor();
                    onSaveSuccess?.();
                },
                onError: (error: any) => {
                    if (error.response?.data?.errors && editorForm) {
                        const errors = error.response.data.errors;
                        
                        if (errors.body) {
                            editorForm.setFieldError('body', t`Invalid Liquid syntax. Please correct it and try again.`);
                            showError(t`The template body contains invalid Liquid syntax. Please correct it and try again.`);
                        } else {
                            handleFormError(editorForm, error, t`Failed to save template`);
                        }
                    } else {
                        showError(t`Failed to save template`);
                    }
                    
                    onError?.(error, t`Failed to save template`);
                },
            });
        } else {
            const params = contextType === 'event'
                ? {eventId: contextId, templateData: data as CreateEmailTemplateRequest}
                : {organizerId: contextId, templateData: data as CreateEmailTemplateRequest};
                
            createMutation.mutate(params, {
                onSuccess: () => {
                    showSuccess(t`Template created successfully`);
                    closeEditor();
                    onSaveSuccess?.();
                },
                onError: (error: any) => {
                    if (error.response?.data?.errors && editorForm) {
                        const errors = error.response.data.errors;
                        
                        if (errors.body) {
                            editorForm.setFieldError('body', t`Invalid Liquid syntax. Please correct it and try again.`);
                            showError(t`The template body contains invalid Liquid syntax. Please correct it and try again.`);
                        } else {
                            handleFormError(editorForm, error, t`Failed to save template`);
                        }
                    } else {
                        showError(t`Failed to create template`);
                    }
                    
                    onError?.(error, t`Failed to create template`);
                },
            });
        }
    };

    const handlePreviewTemplate = (data: { subject: string; body: string; template_type: EmailTemplateType; ctaLabel: string }) => {
        const params = contextType === 'event'
            ? {eventId: contextId, previewData: data}
            : {organizerId: contextId, previewData: data};
            
        previewMutation.mutate(params);
    };

    const templateTypeLabels: Record<EmailTemplateType, string> = {
        'organizer_order_notification': t`New Order Notification`,
        'order_confirmation': t`Order Confirmation`,
        'attendee_ticket': t`Attendee Ticket`,
        'occurrence_cancellation': t`Date Cancellation`,
    };

    const templateDescriptions: Record<EmailTemplateType, string> = {
        'organizer_order_notification': t`Sent to the organizer and opted-in team members when an order is placed`,
        'order_confirmation': t`Sent to customers when they place an order`,
        'attendee_ticket': t`Sent to each attendee with their ticket details`,
        'occurrence_cancellation': t`Sent to attendees when a scheduled date is cancelled`,
    };

    const getTemplateStatusBadge = (template?: EmailTemplate) => {
        if (!template) {
            const fallbackText = contextType === 'event' 
                ? t`Organizer/default template will be used`
                : t`Default template will be used`;
            return (
                <Badge size="sm" variant="light">
                    {fallbackText}
                </Badge>
            );
        }
        
        return (
            <Badge size="sm" variant="light">
                {contextType === 'event' ? t`Event custom template` : t`Custom template`}
            </Badge>
        );
    };

    const TemplateCard = ({
        type,
        template,
        label,
        description
    }: {
        type: EmailTemplateType;
        template?: EmailTemplate;
        label: string;
        description: string;
    }) => (
        <SettingsBlock>
            <Group justify="space-between" align="flex-start" data-testid="email-template-card">
                <div className={classes.templateText}>
                    <Group gap="xs" mb={4}>
                        <IconMail size={16}/>
                        <Text size="sm" fw={600}>{label}</Text>
                        {getTemplateStatusBadge(template)}
                    </Group>
                    <Text size="sm" c="dimmed">
                        {description}
                    </Text>

                    {template && (
                        <Stack gap="xs" mt="sm">
                            <div>
                                <Text size="sm" fw={500}>
                                    <Trans>Subject:</Trans>
                                </Text>
                                <Text size="sm" c="dimmed">
                                    {template.subject}
                                </Text>
                            </div>
                            <div>
                                <Badge
                                    size="xs"
                                    color={template.is_active ? 'teal' : 'red'}
                                    variant="filled"
                                >
                                    {template.is_active ? t`Active` : t`Inactive`}
                                </Badge>
                            </div>
                        </Stack>
                    )}
                </div>

                <Group gap="xs">
                    {template ? (
                        <WriteAccess>
                            <ActionIcon
                                variant="subtle"
                                onClick={() => handleEditTemplate(template)}
                                disabled={isModifyDisabled}
                            >
                                <IconEdit size={16}/>
                            </ActionIcon>
                            <ActionIcon
                                variant="subtle"
                                color="red"
                                onClick={() => handleDeleteTemplate(template)}
                                loading={deleteMutation.isPending}
                                disabled={isModifyDisabled}
                            >
                                <IconTrash size={16}/>
                            </ActionIcon>
                        </WriteAccess>
                    ) : (
                        <CreateButton
                            size="xs"
                            leftSection={<IconPlus size={16}/>}
                            data-testid="email-template-create-button"
                            onClick={() => handleCreateTemplate(type)}
                            disabled={isModifyDisabled}
                        >
                            <Trans>Create Custom Template</Trans>
                        </CreateButton>
                    )}
                </Group>
            </Group>
        </SettingsBlock>
    );

    const getAlertMessage = () => {
        if (contextType === 'event') {
            return (
                <Trans>
                    These templates will override the organizer defaults for this event only.
                    If no custom template is set here, the organizer template will be used instead.
                </Trans>
            );
        }
        return (
            <Trans>
                These templates will be used as defaults for all events in your organization.
                Individual events can override these templates with their own custom versions.
            </Trans>
        );
    };

    return (
        <>
            <SettingsSection title={sectionTitle}>
                <div className={classes.templates}>
                    <LoadingOverlay visible={isLoading}/>

                    <SettingsBlock>
                        {(!isAccountVerified && isAccountFetched) && (
                            <Callout variant="tip">
                                {t`You need to verify your account email before you can modify email templates.`}
                            </Callout>
                        )}

                        {accountRequiresManualVerification && (
                            <Callout variant="tip" title={t`Connect Stripe to enable email template editing`}>
                                {t`Due to the high risk of spam, you must connect a Stripe account before you can modify email templates. This is to ensure that all event organizers are verified and accountable.`}
                                {stripeOrganizerId && (
                                    <div className={classes.calloutAction}>
                                        <Button
                                            component={NavLink}
                                            to={`/manage/organizer/${stripeOrganizerId}/settings/payouts`}
                                            leftSection={<IconBrandStripe size={16}/>}
                                            variant="light"
                                        >
                                            {t`Connect Stripe`}
                                        </Button>
                                    </div>
                                )}
                            </Callout>
                        )}

                        <Callout variant="info" className={classes.lastCallout}>
                            {getAlertMessage()}
                        </Callout>
                    </SettingsBlock>

                    <TemplateCard
                        type="order_confirmation"
                        template={orderConfirmationTemplate}
                        label={templateTypeLabels.order_confirmation}
                        description={templateDescriptions.order_confirmation}
                    />

                    <TemplateCard
                        type="organizer_order_notification"
                        template={organizerOrderNotificationTemplate}
                        label={templateTypeLabels.organizer_order_notification}
                        description={templateDescriptions.organizer_order_notification}
                    />

                    <TemplateCard
                        type="attendee_ticket"
                        template={attendeeTicketTemplate}
                        label={templateTypeLabels.attendee_ticket}
                        description={templateDescriptions.attendee_ticket}
                    />

                    {(contextType === 'organizer' || eventType === EventType.RECURRING) && (
                        <TemplateCard
                            type="occurrence_cancellation"
                            template={occurrenceCancellationTemplate}
                            label={templateTypeLabels.occurrence_cancellation}
                            description={templateDescriptions.occurrence_cancellation}
                        />
                    )}
                </div>
            </SettingsSection>

            <Modal
                opened={editorOpened}
                onClose={closeEditor}
                size="xl"
                withCloseButton={false}
                padding="xl"
            >
                <EmailTemplateEditor
                    templateType={editingType}
                    template={editingTemplate || undefined}
                    defaultTemplate={defaultTemplates?.[editingType]}
                    onSave={handleSaveTemplate}
                    onPreview={handlePreviewTemplate}
                    onClose={closeEditor}
                    isSaving={createMutation.isPending || updateMutation.isPending}
                    isPreviewLoading={previewMutation.isPending}
                    previewData={previewMutation.data}
                />
            </Modal>
        </>
    );
};
