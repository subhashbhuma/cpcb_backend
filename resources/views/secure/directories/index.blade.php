@extends('layouts.app_layout')

@section('content')
    @php
        $addRoute = route('directories.create');
        $exportRoute = route('directories.export');
        $headerButtons = [];

        if (auth()->user()->can('view directory')) {
            $headerButtons[] = '<a href="' . $exportRoute . '" class="btn btn-info"><i class="fa fa-download"></i> Export Excel</a>';
        }
        if (auth()->user()->can('add directory')) {
            $headerButtons[] = '<button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#importDirectoriesModal"><i class="fa fa-upload"></i> Import Excel</button>';
            $headerButtons[] = '<a href="' . $addRoute . '" class="btn btn-primary"><i class="fa fa-plus"></i> Add New</a>';
        }

        $button = !empty($headerButtons)
            ? '<div class="d-flex gap-2 flex-wrap">' . implode(' ', $headerButtons) . '</div>'
            : '';
    @endphp
    <x-page-header title="{{ $pageTitle }}" button="{!! $button !!}" />

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="dt-responsive">
                        <table id="directory-datatable" class="table table-striped table-bordered">
                            <thead>
                                <tr>
                                    <th>Sl. No.</th>
                                    <th>CPCB No.</th>
                                    <th>Name</th>
                                    <th>Designation</th>
                                    <th>Division</th>
                                    <!-- <th>Contact Details</th> -->
                                    <th>Order</th>
                                    <th>Show Order</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @can('add directory')
        <!-- Import Directories Modal -->
        <div class="modal fade" id="importDirectoriesModal" tabindex="-1" aria-labelledby="importDirectoriesModalLabel"
            aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form id="importDirectoriesForm" enctype="multipart/form-data">
                        <div class="modal-header">
                            <h5 class="modal-title" id="importDirectoriesModalLabel">Import Directory Data (Excel)</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-info">
                                <strong>How Import Works:</strong>
                                <ul class="mb-0 mt-1">
                                    <li>You can export the current directory data, edit or add rows, and re-import the same Excel file.</li>
                                    <li>Rows <strong>with an <code>id</code></strong> will <strong>update</strong> the matching existing record.</li>
                                    <li>Rows <strong>without an <code>id</code></strong> (leave <code>id</code> blank) will be <strong>inserted</strong> as new records (<code>name</code> is required).</li>
                                    <li>Leave <code>division_id</code> blank to match by <code>division_name</code>, and leave <code>order_no</code> blank to match by <code>order_title</code>.</li>
                                </ul>
                            </div>

                            <div class="mb-3">
                                <label for="directory_import_file" class="form-label">Select Excel File (.xlsx, .xls, .csv)</label>
                                <input class="form-control" type="file" id="directory_import_file" name="import_file"
                                    accept=".xlsx, .xls, .csv" required>
                            </div>

                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <span class="text-muted small">All directory columns are supported in both files.</span>
                                <div class="d-flex gap-2 flex-wrap">
                                    <a href="{{ route('directories.import.format') }}" class="btn btn-sm btn-outline-success">
                                        <i class="fa fa-file-excel"></i> Download Blank Template
                                    </a>
                                    <a href="{{ route('directories.export') }}" class="btn btn-sm btn-outline-primary">
                                        <i class="fa fa-download"></i> Export Current Data
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" id="importDirectoriesSubmitBtn">
                                <i class="fa fa-upload"></i> Import Data
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
@endsection

@section('pages-scripts')
    <script @cspNonce>
        $(document).ready(function () {
            $('#directory-datatable').DataTable({
                processing: true,
                serverSide: true,
                ordering: false,
                ajax: {
                    url: "{{ route('directories.fetch-for-datatable')}}",
                    type: "POST",
                    data: function (d) {
                        d._token = $('meta[name="csrf-token"]').attr('content');
                    }
                },

                columns: [
                    {
                        data: 'section_serial',
                        searchable: false,
                        width: '8%',
                        render: function (data) {
                            return data;
                        }
                    },

                    {
                        data: 'cpcb_no',
                        name: 'cpcb_no'
                    },
                    {
                        data: 'name', // Shows English name by default
                        name: 'name'
                    },
                    {
                        data: 'designation',
                        name: 'designation'
                    },
                    {
                        data: 'division.title',
                        name: 'division.title',
                        render: function (data) {
                            return data ? data : '<span class="text-muted">N/A</span>';
                        }
                    },
                    // {
                    //     data: null,
                    //     name: 'email',
                    //     render: function (data) {
                    //         let contact = '';
                    //         if (data.email) contact += '<div><i class="fa fa-envelope small"></i> ' + data.email + '</div>';
                    //         if (data.mobile_no) contact += '<div><i class="fa fa-phone small"></i> ' + data.mobile_no + '</div>';
                    //         if (data.ext_number) contact += '<div><i class="fa fa-phone-square small"></i> Ext: ' + data.ext_number + '</div>';
                    //         return contact ? contact : '<span class="text-muted">No Contact</span>';
                    //     }
                    // },
                    {
                        data: 'division_order.title',
                        name: 'division_order.title',
                        className: 'text-center'
                    },
                    {
                        data: 'show_order',
                        name: 'show_order',
                        className: 'text-center'
                    },
                    // {
                    //     data: null,
                    //     name: 'is_approved',
                    //     width: '10%',
                    //     render: function (data, type, row) {
                    //         if (data.is_approved == 1) {
                    //             return '<span class="badge bg-success">' + data.is_approved_desc + '</span>';
                    //         } else if (data.is_approved == 2) {
                    //             return '<span class="badge bg-danger">' + data.is_approved_desc + '</span>';
                    //         } else {
                    //             return '<span class="badge bg-warning">' + data.is_approved_desc + '</span>';
                    //         }
                    //     }
                    // },
                    {
                        data: null,
                        name: 'is_published',
                        width: '10%',
                        render: function (data, type, row) {
                            if (data.is_published == 1) {
                                return '<span class="badge bg-success">' + data.is_published_desc + '</span>';
                            } else {
                                return '<span class="badge bg-warning">' + data.is_published_desc + '</span>';
                            }
                        }
                    },
                    {
                        data: 'action',
                        name: 'action',
                        width: '15%',
                    }
                ]
            });

            $(document).on('click', '.delete-btn', function () {
                let id = $(this).data('id');
                Swal.fire({
                    title: "Are you sure?",
                    text: "You want to delete this directory entry.",
                    icon: "warning",
                    showCancelButton: true,
                    confirmButtonColor: "#d33",
                    confirmButtonText: "Yes, delete it!",
                    cancelButtonText: "Cancel"
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: "{{ route('directories.destroy', ':id') }}".replace(':id', id),
                            type: "POST",
                            headers: {
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                            },
                            beforeSend: function () {
                                showLoader();
                            },
                            success: function (response) {
                                hideLoader();
                                Swal.fire("Deleted!", response.message, "success");
                                $('#directory-datatable').DataTable().ajax.reload();
                            },
                            error: function (xhr) {
                                hideLoader();
                                Swal.fire("Error!", "Something went wrong while deleting.", "error");
                            }
                        });
                    }
                });
            });

            $('#importDirectoriesForm').on('submit', function (e) {
                e.preventDefault();
                let form = this;
                let formData = new FormData(form);
                let submitBtn = $('#importDirectoriesSubmitBtn');
                let originalText = submitBtn.html();

                submitBtn.html('<i class="fa fa-spinner fa-spin"></i> Importing...').prop('disabled', true);

                $.ajax({
                    url: "{{ route('directories.import') }}",
                    type: "POST",
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function (response) {
                        submitBtn.html(originalText).prop('disabled', false);
                        $('#importDirectoriesModal').modal('hide');
                        form.reset();

                        if (response.success) {
                            let detailsHtml = '';
                            if (Array.isArray(response.errors) && response.errors.length > 0) {
                                let safeErrors = response.errors.map(function (err) {
                                    return $('<div>').text(err).html();
                                });
                                detailsHtml = '<hr><div class="text-start small text-danger"><strong>Skipped Rows:</strong><ul class="mb-0 mt-1"><li>' + safeErrors.join('</li><li>') + '</li></ul></div>';
                            }

                            Swal.fire({
                                title: "Imported!",
                                html: $('<div>').text(response.message).html() + detailsHtml,
                                icon: response.skipped_count > 0 ? "warning" : "success",
                                confirmButtonText: "OK"
                            }).then(() => {
                                $('#directory-datatable').DataTable().ajax.reload(null, false);
                            });
                        } else {
                            toastr.error(response.message || 'Import failed.');
                        }
                    },
                    error: function (xhr) {
                        submitBtn.html(originalText).prop('disabled', false);
                        let message = 'An error occurred during import.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            message = xhr.responseJSON.message;
                        }
                        if (xhr.responseJSON && xhr.responseJSON.errors) {
                            message = Object.values(xhr.responseJSON.errors).flat().join('\n');
                        }
                        Swal.fire({
                            title: "Import Error",
                            text: message,
                            icon: "error"
                        });
                    }
                });
            });
        });
    </script>
@endsection
