export type Webhook = {
  id: number;
  url: string;
  events: string[];
  is_active: boolean;
  created_at: string;
  updated_at: string;
};
