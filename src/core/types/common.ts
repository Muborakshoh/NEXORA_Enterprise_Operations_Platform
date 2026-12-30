/** Paging of every list endpoint: at most 200 rows, 50 by default. */
export interface PageParams {
  limit?: number;
  offset?: number;
}
