         <script src="{{ asset('js/workload-override.js') }}" defer></script>
     @if ($selectedFaculty)
         <script>
             window.ADMIN_SCHEDULE_URLS = {
                 store: @json(route('admin.schedules.store')),
                 update: @json(route('admin.schedules.update', ['id' => '__ID__'])),
                 destroy: @json(route('admin.schedules.destroy', ['id' => '__ID__'])),
                 semester: @json($semester->sem_id),
             };
         </script>
         <script src="{{ asset('js/admin-schedules.js') }}?v={{ filemtime(public_path('js/admin-schedules.js')) }}" defer></script>
     @endif