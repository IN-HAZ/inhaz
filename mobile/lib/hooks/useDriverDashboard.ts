import { useQuery, useMutation, useQueryClient } from "@tanstack/react-query";
import { driverApi, DashboardSummaryResponse, ToggleOnlineResponse } from "@/lib/api/driver";
import { queryKeys } from "@/lib/api/queryKeys";

export function useDriverDashboard() {
  const queryClient = useQueryClient();

  const dashboardQuery = useQuery<DashboardSummaryResponse>({
    queryKey: queryKeys.driver.dashboard,
    queryFn: () => driverApi.getDashboardSummary(),
    refetchInterval: 10000,
  });

  const toggleOnlineMutation = useMutation<ToggleOnlineResponse, Error>({
    mutationFn: () => driverApi.toggleOnline(),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: queryKeys.driver.dashboard });
    },
  });

  const updateLocationMutation = useMutation<{ active_trip_id?: number | null }, Error, { latitude: number; longitude: number }>({
    mutationFn: ({ latitude, longitude }) => driverApi.updateLocation(latitude, longitude),
  });

  return {
    summary: dashboardQuery.data,
    isLoading: dashboardQuery.isLoading,
    isRefetching: dashboardQuery.isRefetching,
    error: dashboardQuery.error,
    refetch: dashboardQuery.refetch,
    toggleOnline: toggleOnlineMutation.mutateAsync,
    isTogglingOnline: toggleOnlineMutation.isPending,
    updateLocation: updateLocationMutation.mutateAsync,
  };
}
