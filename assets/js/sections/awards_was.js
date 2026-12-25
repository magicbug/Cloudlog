// Initialize DataTable for summary
$('.tablesummary').DataTable({
    info: false,
    searching: false,
    ordering: false,
    "paging": false,
    "language": {
        url: getDataTablesLanguageUrl(),
    },
    dom: 'Bfrtip',
    buttons: [
        'csv'
    ]
});

// Helper function to update statistics cards based on visible rows
function updateWasStatistics() {
    const table = document.getElementById('was_table');
    if (!table) return;
    const rows = table.querySelectorAll('tbody tr');

    let workedCount = 0;
    let confirmedCount = 0;

    rows.forEach((row) => {
        const isVisible = row.offsetParent !== null || row.style.display === '';
        if (isVisible || row.style.display !== 'none') {
            const cells = row.querySelectorAll('td');

            if (cells.length > 1) {
                let hasWorked = false;
                let hasConfirmed = false;

                for (let i = 1; i < cells.length; i++) {
                    const cellValue = cells[i].textContent.trim();
                    if (cellValue && cellValue !== '-') {
                        hasWorked = true;
                        if (cellValue.toUpperCase().includes('C')) {
                            hasConfirmed = true;
                        }
                    }
                }

                if (hasWorked) workedCount++;
                if (hasConfirmed) confirmedCount++;
            }
        }
    });

    const statsCards = document.querySelectorAll('.stats-card');
    statsCards.forEach(card => {
        const labels = card.querySelectorAll('.progress-label');
        labels.forEach(label => {
            const parent = label.parentElement;
            if (label.textContent.includes('Total Worked')) {
                const numberDiv = parent.querySelector('.stats-number');
                if (numberDiv) {
                    numberDiv.textContent = workedCount;
                }
            } else if (label.textContent.includes('Total Confirmed')) {
                const numberDiv = parent.querySelector('.stats-number');
                if (numberDiv) {
                    numberDiv.textContent = confirmedCount;
                }
            }
        });
    });

    const milestoneCard = document.querySelector('.stats-card.milestone');
    if (milestoneCard) {
        const cols = milestoneCard.querySelectorAll('.col-6');
        cols.forEach(col => {
            const label = col.querySelector('div:first-child');
            const indicator = col.querySelector('div:nth-child(2)');

            if (label && indicator) {
                if (label.textContent.includes('All Worked')) {
                    indicator.textContent = workedCount === 50 ? '✓' : '✗';
                    indicator.style.color = workedCount === 50 ? '#28a745' : '#dc3545';
                } else if (label.textContent.includes('All Confirmed')) {
                    indicator.textContent = confirmedCount === 50 ? '✓' : '✗';
                    indicator.style.color = confirmedCount === 50 ? '#28a745' : '#dc3545';
                }
            }
        });
    }
}

document.addEventListener('DOMContentLoaded', function() {
    setTimeout(function() {
        updateWasStatistics();
    }, 500);
});

const searchInput = document.getElementById('searchInput');
if (searchInput) {
    searchInput.addEventListener('keyup', function() {
        const searchTerm = this.value.toLowerCase();
        const table = document.getElementById('was_table');
        if (!table) return;
        const rows = table.querySelectorAll('tbody tr');

        rows.forEach(row => {
            const state = row.querySelectorAll('td')[0].textContent.toLowerCase();

            if (state.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });

        updateWasStatistics();
    });
}

document.querySelectorAll('.sortable').forEach(header => {
    header.addEventListener('click', function() {
        const table = document.getElementById('was_table');
        if (!table) return;
        const column = parseInt(this.dataset.column);
        const tbody = table.querySelector('tbody');
        const rows = Array.from(tbody.querySelectorAll('tr'));

        const isAsc = this.classList.contains('asc');
        document.querySelectorAll('.sortable').forEach(h => h.classList.remove('asc', 'desc'));

        if (isAsc) {
            this.classList.add('desc');
            rows.reverse();
        } else {
            this.classList.add('asc');
            rows.sort((a, b) => {
                const aVal = a.querySelectorAll('td')[column].textContent.trim();
                const bVal = b.querySelectorAll('td')[column].textContent.trim();

                const aNum = parseFloat(aVal);
                const bNum = parseFloat(bVal);
                if (!isNaN(aNum) && !isNaN(bNum)) {
                    return aNum - bNum;
                }

                return aVal.localeCompare(bVal);
            });
        }

        rows.forEach(row => tbody.appendChild(row));
        updateWasStatistics();
    });
});

if (isDarkModeTheme()) {
    $(".buttons-csv").css("color", "white");
}

function applyPreset(preset) {
    const form = document.getElementById('wasForm');
    form.querySelectorAll('input[type="checkbox"]').forEach(cb => cb.checked = false);
    const allQslTypes = ['qsl', 'lotw', 'eqsl'];

    switch(preset) {
        case 'confirmed':
            document.getElementById('confirmed').checked = true;
            allQslTypes.forEach(type => {
                const el = document.getElementById(type);
                if (el) el.checked = true;
            });
            break;
        case 'worked':
            document.getElementById('worked').checked = true;
            allQslTypes.forEach(type => {
                const el = document.getElementById(type);
                if (el) el.checked = true;
            });
            break;
        case 'unworked':
            document.getElementById('notworked').checked = true;
            allQslTypes.forEach(type => {
                const el = document.getElementById(type);
                if (el) el.checked = true;
            });
            break;
    }

    form.submit();
}

function resetFilters() {
    const form = document.getElementById('wasForm');
    form.reset();
    document.getElementById('worked').checked = true;
    document.getElementById('confirmed').checked = true;
    document.getElementById('qsl').checked = true;
    document.getElementById('lotw').checked = true;
    form.submit();
}

function exportTableToCSV(filename) {
    const table = document.getElementById('was_table');
    if (!table) return;
    let csv = [];

    const headers = Array.from(table.querySelectorAll('thead tr td')).map(h => h.textContent.trim());
    csv.push(headers.join(','));

    const rows = table.querySelectorAll('tbody tr');
    rows.forEach(row => {
        if (row.style.display !== 'none') {
            const cells = Array.from(row.querySelectorAll('td')).map(cell => {
                let text = cell.textContent.trim();
                text = text.replace(/"/g, '""');
                return '"' + text + '"';
            });
            csv.push(cells.join(','));
        }
    });

    const blob = new Blob([csv.join('\n')], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    window.URL.revokeObjectURL(url);
    document.body.removeChild(a);
}
