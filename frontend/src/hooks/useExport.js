import axiosClient from "../axiosClient.js";
import {useSnackbar} from "@contexts/SnackbarContext.jsx";
import {Button} from "@mui/material";
import {useCallback} from "react";
import {extractDownloadFilename} from "@helpers/downloadHelper.js";

export const useExport = () => {
    const {showSnackbar} = useSnackbar();

    const exportAsExcel = useCallback(async (url, params, method = "get") => {
        const finalParams = typeof params === 'function' ? params() : params;
        if (!finalParams) return;
        finalParams.export = "excel";

        const snackbarId = showSnackbar('جاري تحميل التقرير', "info")
        let response = method === "get" ? await axiosClient.get(url, {params: finalParams, responseType: "blob"})
            : await axiosClient.post(url, finalParams, {responseType: "blob"})
        if (response.status !== 200) {
            showSnackbar(response.data.message, "error");
        } else {
            const fallbackFilename = "تقرير" + new Date(Date.now()).toISOString() + ".xlsx";
            const filename = extractDownloadFilename(response.headers["content-disposition"], fallbackFilename);

            const blob = new Blob([response.data]);
            const urlBlob = window.URL.createObjectURL(blob);

            const link = document.createElement("a");
            link.href = urlBlob;
            link.setAttribute("download", filename);

            document.body.appendChild(link);
            link.click();

            link.remove();
            window.URL.revokeObjectURL(urlBlob);
            showSnackbar("تم تحميل التقرير بنجاح", "success")
        }
    }, [])
    return {exportAsExcel}
}
