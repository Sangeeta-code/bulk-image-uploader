jQuery(document).ready(function($) {
    
    $('#bulk-image-updater-form').on('submit', function(e) {
        e.preventDefault();
        
        var csvFile = $('#csv_file')[0].files[0];
        
        if (!csvFile) {
            alert('Please select a CSV file');
            return;
        }
        
        if (!csvFile.name.endsWith('.csv')) {
            alert('Please upload a valid CSV file');
            return;
        }
        
        var formData = new FormData();
        formData.append('action', 'process_image_updates');
        formData.append('nonce', bulkImageUpdater.nonce);
        formData.append('csv_file', csvFile);
        formData.append('download_images', $('#download_images').is(':checked') ? '1' : '0');
        
        // Disable the submit button
        var $submitBtn = $('#process-updates-btn');
        $submitBtn.prop('disabled', true).html('Processing... <span class="spinner"></span>');
        
        // Show progress section
        $('#update-progress').show();
        $('#update-results').hide();
        $('#progress-log').html('');
        $('#progress-bar').css('width', '0%');
        $('#progress-text').text('Starting...');
        
        // Log start
        addLogEntry('Starting bulk image update process...', 'info');
        
        $.ajax({
            url: bulkImageUpdater.ajax_url,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    displayResults(response.data);
                } else {
                    addLogEntry('Error: ' + response.data.message, 'error');
                    alert('Error: ' + response.data.message);
                }
            },
            error: function(xhr, status, error) {
                addLogEntry('AJAX Error: ' + error, 'error');
                alert('An error occurred: ' + error);
            },
            complete: function() {
                // Re-enable the submit button
                $submitBtn.prop('disabled', false).html('Process Updates');
            }
        });
    });
    
    function displayResults(data) {
        var total = data.total || 0;
        var success = data.success || 0;
        var failed = data.failed || 0;
        var details = data.details || [];
        
        // Update progress bar to 100%
        $('#progress-bar').css('width', '100%').text('100%');
        $('#progress-text').text('Completed: ' + total + ' products processed');
        
        // Show results section
        $('#update-results').show();
        
        // Display summary
        var summaryHtml = '<h3>Summary</h3>';
        summaryHtml += '<div class="summary-stat"><strong class="stat-total">' + total + '</strong> Total</div>';
        summaryHtml += '<div class="summary-stat"><strong class="stat-success">' + success + '</strong> Successful</div>';
        summaryHtml += '<div class="summary-stat"><strong class="stat-failed">' + failed + '</strong> Failed</div>';
        
        $('#results-summary').html(summaryHtml);
        
        // Display details table
        if (details.length > 0) {
            var tableHtml = '<h3>Detailed Results</h3>';
            tableHtml += '<table>';
            tableHtml += '<thead><tr><th>Status</th><th>Product URL</th><th>Product Name</th><th>Image URL</th><th>Message</th></tr></thead>';
            tableHtml += '<tbody>';
            
            details.forEach(function(item) {
                var statusClass = item.success ? 'status-success' : 'status-failed';
                var statusText = item.success ? '✓ Success' : '✗ Failed';
                var productName = item.product_name || 'N/A';
                
                tableHtml += '<tr>';
                tableHtml += '<td class="' + statusClass + '">' + statusText + '</td>';
                tableHtml += '<td><a href="' + escapeHtml(item.product_url) + '" target="_blank">' + escapeHtml(item.product_url) + '</a></td>';
                tableHtml += '<td>' + escapeHtml(productName) + '</td>';
                tableHtml += '<td>' + escapeHtml(item.image_url) + '</td>';
                tableHtml += '<td>' + escapeHtml(item.message) + '</td>';
                tableHtml += '</tr>';
                
                // Add to log
                addLogEntry(item.message, item.success ? 'success' : 'error');
            });
            
            tableHtml += '</tbody></table>';
            $('#results-details').html(tableHtml);
        }
        
        // Scroll to results
        $('html, body').animate({
            scrollTop: $('#update-results').offset().top - 50
        }, 500);
    }
    
    function addLogEntry(message, type) {
        type = type || 'info';
        var className = 'log-' + type;
        var timestamp = new Date().toLocaleTimeString();
        var logHtml = '<div class="log-entry ' + className + '">[' + timestamp + '] ' + escapeHtml(message) + '</div>';
        $('#progress-log').append(logHtml);
        
        // Auto-scroll to bottom
        var logDiv = document.getElementById('progress-log');
        logDiv.scrollTop = logDiv.scrollHeight;
    }
    
    function escapeHtml(text) {
        if (!text) return '';
        var map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.toString().replace(/[&<>"']/g, function(m) { return map[m]; });
    }
});
