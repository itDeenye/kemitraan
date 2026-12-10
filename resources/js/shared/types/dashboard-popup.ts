export interface DashboardPopup {
    id: string;
    type: "birthday" | "birthdays" | "monthly_points";
    title: string;
    message: string;
    action?: { label: string; to: string };
    members?: {
        id: number;
        name: string;
        code: string;
        level: string | null;
        mobile_phone: string | null;
        contact_url: string | null;
    }[];
    progress?: {
        period: string;
        label: string;
        total_points: number;
        minimum_points: number;
        remaining_points: number;
        threshold: number | null;
    };
}

export interface DashboardPopupResponse {
    date: string;
    timezone: string;
    viewer_id: number;
    popups: DashboardPopup[];
}
