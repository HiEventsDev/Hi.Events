import {api} from "./client";
import {GenericDataResponse, IdParam, InviteUserRequest, TeamAccessRequest, User, UserRole} from "../types";

export interface UserMeRequest {
    first_name: string;
    last_name: string;
    email: string;
    timezone: string;
    password: string;
    password_confirmation: string;
    password_current: string;
    locale: string;
    marketing_opt_in?: boolean;
    notify_new_orders?: boolean;
    show_feature_tips?: boolean;
    confirmation_password?: string;
    reauth_proof?: string;
}

export interface UpdateUserRequest extends Partial<TeamAccessRequest> {
    first_name: string;
    last_name: string;
    role?: UserRole;
    status?: string;
}

export const userClient = {
    confirmEmailAddress: async (userId: IdParam, token: string) => {
        const response = await api.post<GenericDataResponse<User>>(`users/${userId}/confirm-email/${encodeURIComponent(token)}`);
        return response.data;
    },
    confirmEmailChange: async (userId: IdParam, token: string) => {
        const response = await api.post<GenericDataResponse<User>>(`users/${userId}/email-change/${encodeURIComponent(token)}`);
        return response.data;
    },
    cancelEmailChange: async (userId: IdParam) => {
        const response = await api.delete<GenericDataResponse<User>>(`users/${userId}/email-change`);
        return response.data;
    },
    updateMe: async (updateParams: Partial<UserMeRequest>) => {
        const response = await api.put<GenericDataResponse<User>>(`users/me`, updateParams);
        return response.data;
    },
    updateUser: async (userId: IdParam, updateParams: UpdateUserRequest) => {
        const response = await api.put<GenericDataResponse<User>>(`users/${userId}`, updateParams);
        return response.data;
    },
    all: async () => {
        const response = await api.get<GenericDataResponse<User[]>>('users');
        return response.data;
    },
    invite: async (userData: InviteUserRequest) => {
        const response = await api.post<GenericDataResponse<User>>(`users`, userData);
        return response.data;
    },
    me: async () => {
        const response = await api.get<GenericDataResponse<User>>('users/me');
        return response.data;
    },
    resendInvitation: async (userId: IdParam) => {
        const response = await api.post(`users/${userId}/invitation`);
        return response.data;
    },
    findByID: async (userId: IdParam) => {
        const response = await api.get<GenericDataResponse<User>>(`users/${userId}`);
        return response.data;
    },
    resetTwoFactor: async (userId: IdParam) => {
        await api.post(`users/${userId}/two-factor/reset`);
    },
    deleteInvitation: async (userId: IdParam) => {
        const response = await api.delete(`users/${userId}/invitation`);
        return response.data;
    },
    resendConfirmation: async (userId: IdParam) => {
        const response = await api.post(`users/${userId}/resend-email-confirmation`);
        return response.data;
    },
    confirmEmailAddressWithCode: async (userId: IdParam, code: IdParam) => {
        const response = await api.post(`users/${userId}/confirm-email-with-code`, {code});
        return response.data;
    },
};
