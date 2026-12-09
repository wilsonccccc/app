export type SessionItem = {
  url: string;
  type: "image" | "video";
  name?: string;
};

export type UploadSession = {
  token: string;
  status: "pending" | "completed";
  is_pending: boolean;
  is_expired: boolean;
  expires_at: string;
  items: SessionItem[];
};
