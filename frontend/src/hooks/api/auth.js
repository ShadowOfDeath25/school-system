import {useMutation, useQuery, useQueryClient} from '@tanstack/react-query'
import axiosClient from "../../axiosClient.js";

export const useLogin = () => {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async (credentials) => {
            await axiosClient.get("/csrf-cookie");
            const response = await axiosClient.post("/login", credentials);
            return response.data.user;
        }, onSuccess: (data) => {
            queryClient.setQueryData(["currentUser"], {...data});
        }, onError: (error) => {
            const errorMessage = error.response?.data?.message || "حدث خطأ في تسجيل الدخول";

        }
    });
};
export const useLogout = () => {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async () => {
            await axiosClient.post("/logout");
        },
        onSuccess: () => {
            sessionStorage.removeItem("students_by_parent_lookup");
            queryClient.invalidateQueries({
                queryKey: ["currentUser"]
            });
        },
        onError: (error) => {
            console.error("Logout failed on server:", error);

        }
    });
};
export const useCurrentUser = () => {
    return useQuery({
        queryKey: ["currentUser"],
        queryFn: async () => {
            const response = await axiosClient.get("/user");
            return response.data.user;
        },
        retry: false,
        refetchOnWindowFocus: false,
        staleTime: Infinity,
    });
};
