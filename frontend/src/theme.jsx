import { createTheme } from '@mui/material/styles';

const theme = createTheme({
    palette: {
        primary: {
            main: '#bfa15c',
            contrastText: '#1b223c',
        },
        error: {
            main: '#be434a',
            contrastText: '#fefffe',
        },
    },
    components: {
        MuiButton: {
            styleOverrides: {
                root: {
                    borderRadius: '10px',
                    textTransform: 'none',
                    fontWeight: 500,
                    fontSize: '16px',
                    padding: '10px 20px',
                    lineHeight: 1.2,
                },
                containedPrimary: {
                    '&:hover': {
                        backgroundColor: '#a88a3e',
                    },
                    '&.Mui-disabled': {
                        backgroundColor: 'rgba(255, 255, 255, 0.1)',
                        color: 'rgba(255, 255, 255, 0.35)',
                    },
                },
                containedError: {
                    '&:hover': {
                        backgroundColor: '#a83339',
                    },
                    '&.Mui-disabled': {
                        backgroundColor: 'rgba(255, 255, 255, 0.1)',
                        color: 'rgba(255, 255, 255, 0.35)',
                    },
                },
                outlinedPrimary: {
                    borderColor: '#bfa15c',
                    color: '#bfa15c',
                    '&:hover': {
                        backgroundColor: 'rgba(191, 161, 92, 0.08)',
                        borderColor: '#bfa15c',
                    },
                    '&.Mui-disabled': {
                        borderColor: 'rgba(255, 255, 255, 0.35)',
                        color: 'rgba(255, 255, 255, 0.35)',
                    },
                },
                text: {
                    '&:hover': {
                        backgroundColor: 'rgba(191, 161, 92, 0.08)',
                    },
                },
            },
        },
        MuiMenu: {
            styleOverrides: {
                paper: {
                    backgroundColor: '#222943',
                    color: '#fefffe',
                    border: '1px solid rgba(191, 161, 92, 0.38)',
                    borderRadius: '12px',
                    boxShadow: '0 12px 28px rgba(0, 0, 0, 0.45)',
                    marginTop: '4px',
                    backgroundImage: 'none',
                },
            },
        },
        MuiMenuItem: {
            styleOverrides: {
                root: {
                    fontSize: '14px',
                    borderRadius: '8px',
                    margin: '2px 6px',
                    padding: '8px 12px',
                    color: '#fefffe',
                    '&:hover': {
                        backgroundColor: 'rgba(255, 255, 255, 0.08)',
                    },
                    '&.Mui-selected': {
                        backgroundColor: 'rgba(191, 161, 92, 0.22)',
                        color: '#cbab62',
                        fontWeight: 600,
                    },
                    '&.Mui-selected:hover': {
                        backgroundColor: 'rgba(191, 161, 92, 0.3)',
                    },
                    '&.Mui-disabled': {
                        opacity: 0.5,
                        color: 'rgba(254, 255, 254, 0.5)',
                    },
                },
            },
        },
        MuiDialog: {
            styleOverrides: {
                paper: {
                    backgroundColor: '#1b223c',
                    color: '#fefffe',
                    borderRadius: '16px',
                    border: '1px solid rgba(191, 161, 92, 0.32)',
                    boxShadow: '0 24px 56px -6px rgba(1, 4, 14, 0.92), 0 10px 22px -4px rgba(1, 4, 14, 0.72), 0 0 32px -4px rgba(191, 161, 92, 0.2), inset 0 1px 0 rgba(255, 255, 255, 0.09)',
                    backgroundImage: 'none',
                },
            },
        },
        MuiDialogTitle: {
            styleOverrides: {
                root: {
                    color: '#fefffe',
                    fontWeight: 700,
                    borderBottom: '1px solid rgba(254, 255, 254, 0.08)',
                    padding: '16px 24px',
                },
            },
        },
        MuiDialogActions: {
            styleOverrides: {
                root: {
                    borderTop: '1px solid rgba(254, 255, 254, 0.08)',
                    padding: '14px 24px',
                },
            },
        },
        MuiRadio: {
            styleOverrides: {
                root: {
                    color: 'rgba(191, 161, 92, 0.7)',
                    '&.Mui-checked': {
                        color: '#bfa15c',
                    },
                },
            },
        },
        MuiCheckbox: {
            styleOverrides: {
                root: {
                    color: 'rgba(191, 161, 92, 0.7)',
                    '&.Mui-checked': {
                        color: '#bfa15c',
                    },
                },
            },
        },
        MuiTooltip: {
            styleOverrides: {
                tooltip: {
                    backgroundColor: '#222943',
                    color: '#fefffe',
                    border: '1px solid rgba(191, 161, 92, 0.35)',
                    borderRadius: '8px',
                    fontSize: '12px',
                },
            },
        },
        MuiChip: {
            styleOverrides: {
                sizeSmall: {
                    height: 'auto',
                    minHeight: '28px',
                },
                sizeMedium: {
                    height: 'auto',
                    minHeight: '34px',
                },
                labelSmall: {
                    padding: '4px 12px',
                    lineHeight: 1.45,
                },
                labelMedium: {
                    padding: '6px 14px',
                    lineHeight: 1.45,
                },
                filledDefault: {
                    backgroundColor: 'rgba(255, 255, 255, 0.12)',
                    color: '#fefffe',
                    border: '1px solid rgba(191, 161, 92, 0.35)',
                    fontWeight: 500,
                    '&.MuiChip-clickable:hover': {
                        backgroundColor: 'rgba(255, 255, 255, 0.18)',
                    },
                },
                outlinedDefault: {
                    backgroundColor: 'rgba(255, 255, 255, 0.04)',
                    color: 'rgba(254, 255, 254, 0.9)',
                    borderColor: 'rgba(191, 161, 92, 0.4)',
                    fontWeight: 500,
                    '&.MuiChip-clickable:hover': {
                        backgroundColor: 'rgba(191, 161, 92, 0.14)',
                        borderColor: '#bfa15c',
                    },
                },
            },
        },
        MuiPaginationItem: {
            styleOverrides: {
                root: {
                    color: '#fefffe',
                    '&:hover': {
                        backgroundColor: 'rgba(191, 161, 92, 0.16)',
                    },
                    '&.Mui-selected': {
                        backgroundColor: '#bfa15c',
                        color: '#1b223c',
                        fontWeight: 700,
                        '&:hover': {
                            backgroundColor: '#a88a3e',
                        },
                    },
                },
                ellipsis: {
                    color: 'rgba(254, 255, 254, 0.65)',
                },
            },
        },
    },
});

export default theme;
