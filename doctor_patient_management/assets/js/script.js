(function () {
    'use strict';

    const storedTheme = localStorage.getItem('caredesk-theme');
    if (storedTheme === 'dark') {
        document.body.classList.add('dark-mode');
    }

    document.addEventListener('DOMContentLoaded', function () {
        const appShell = document.querySelector('.app-shell');
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const sidebarCollapseBtn = document.getElementById('sidebarCollapseBtn');
        const themeToggle = document.getElementById('themeToggle');

        if (appShell && localStorage.getItem('caredesk-sidebar') === 'collapsed') {
            appShell.classList.add('sidebar-collapsed');
        }

        if (sidebarToggle && sidebar) {
            sidebarToggle.addEventListener('click', function () {
                appShell.classList.toggle('sidebar-open');
            });
        }

        if (sidebarCollapseBtn && sidebar) {
            sidebarCollapseBtn.addEventListener('click', function () {
                appShell.classList.toggle('sidebar-collapsed');
                localStorage.setItem('caredesk-sidebar', appShell.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded');
            });
        }

        document.addEventListener('click', function (event) {
            if (!appShell || !sidebar || !appShell.classList.contains('sidebar-open')) return;
            if (sidebar.contains(event.target) || sidebarToggle.contains(event.target)) return;
            appShell.classList.remove('sidebar-open');
        });

        if (themeToggle) {
            themeToggle.addEventListener('click', function () {
                document.body.classList.toggle('dark-mode');
                localStorage.setItem('caredesk-theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
            });
        }

        // Stops a double click from saving the same form twice.
        document.querySelectorAll('form[data-once]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.dataset.sent) { event.preventDefault(); return; }
                form.dataset.sent = '1';
            });
        });
        window.addEventListener('pageshow', function () {
            document.querySelectorAll('form[data-once]').forEach(function (form) { delete form.dataset.sent; });
        });

        document.querySelectorAll('.needs-validation').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            });
        });

        const dob = document.getElementById('dob');
        const age = document.getElementById('age');
        const weight = document.getElementById('weight');
        const height = document.getElementById('height');
        const bmi = document.getElementById('bmi');

        function calculateAge() {
            if (!dob || !age || !dob.value) return;
            const birth = new Date(dob.value);
            const today = new Date();
            let years = today.getFullYear() - birth.getFullYear();
            const monthDiff = today.getMonth() - birth.getMonth();
            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) {
                years -= 1;
            }
            age.value = years >= 0 ? years : '';
        }

        function calculateBmi() {
            if (!weight || !height || !bmi) return;
            const kg = parseFloat(weight.value);
            const cm = parseFloat(height.value);
            if (!kg || !cm) {
                bmi.value = '';
                return;
            }
            const meters = cm / 100;
            bmi.value = (kg / (meters * meters)).toFixed(2);
        }

        if (dob) {
            dob.addEventListener('change', calculateAge);
            calculateAge();
        }

        [weight, height].forEach(function (input) {
            if (input) input.addEventListener('input', calculateBmi);
        });
        calculateBmi();

        const patientsTable = window.jQuery ? $('#patientsTable') : null; // the login page has no jQuery

        if (window.jQuery && patientsTable.length && patientsTable.find('tbody tr.patient-row').length) {
            const dt = patientsTable.DataTable({
                paging: false,
                info: false,
                responsive: true,
                order: [[0, 'asc']],
                dom: 't',
                searching: false
            });

            if ($.fn.dataTable.Buttons) {
                new $.fn.dataTable.Buttons(dt, {
                    buttons: [
                        { extend: 'excelHtml5', className: 'unified-btn unified-btn-secondary', text: '<i class="fa-solid fa-file-excel me-1" style="color:#10b981;"></i> Excel' },
                        { extend: 'pdfHtml5', className: 'unified-btn unified-btn-secondary', text: '<i class="fa-solid fa-file-pdf me-1" style="color:#ef4444;"></i> PDF' },
                        { extend: 'print', className: 'unified-btn unified-btn-secondary', text: '<i class="fa-solid fa-print me-1" style="color:#64748b;"></i> Print' }
                    ]
                });
                
                const container = $('#dtButtonsContainer');
                if (container.length) {
                    dt.buttons().container().appendTo(container);
                } else {
                    dt.buttons().container().insertBefore(patientsTable);
                }
            }
        }

        document.querySelectorAll('.delete-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('deletePatientId').value = button.dataset.id;
                document.getElementById('deletePatientName').textContent = button.dataset.name;
            });
        });

        document.querySelectorAll('.toast').forEach(function (toastElement) {
            const toast = new bootstrap.Toast(toastElement, { delay: 3500 });
            toast.show();
        });

        if (window.Chart && window.dashboardData) {
            const monthlyCanvas = document.getElementById('monthlyChart');
            const genderCanvas = document.getElementById('genderChart');

            if (monthlyCanvas) {
                new Chart(monthlyCanvas, {
                    type: 'line',
                    data: {
                        labels: window.dashboardData.monthlyLabels,
                        datasets: [{
                            label: 'Patients',
                            data: window.dashboardData.monthlyValues,
                            borderColor: '#1f9bb4',
                            backgroundColor: 'rgba(31, 155, 180, .16)',
                            fill: true,
                            tension: .35
                        }]
                    },
                    options: {
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                    }
                });
            }

            if (genderCanvas) {
                new Chart(genderCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: window.dashboardData.genderLabels,
                        datasets: [{
                            data: window.dashboardData.genderValues,
                            backgroundColor: ['#1f9bb4', '#e55068', '#f6b93b']
                        }]
                    },
                    options: { cutout: '65%' }
                });
            }
        }
    });
})();
