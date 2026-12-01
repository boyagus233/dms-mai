<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

use App\Models\DocumentTemplate;
use App\Services\FileService;

use Exception;
use RealRashid\SweetAlert\Facades\Alert;

class DocumentTemplateController extends Controller
{

  public function index()
  {
    $documentTemplates = DocumentTemplate::all();

    $title = 'Delete Document Template!';
    $text = "Are you sure you want to delete?";
    confirmDelete($title, $text);

    return view('content.document-template.index',compact('documentTemplates'));
  }

    public function indexDownload()
  {
    $documentTemplates = DocumentTemplate::all();

    return view('content.document-template.index-download',compact('documentTemplates'));
  }

  public function create()
  {
      return view('content.document-template.add');
  }

  public function store(Request $request)
  {
    try {
      $request->validate([
        'file' => 'nullable|file|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png|max:20480',
      ]);
      $data = $request->except(['file']);
      if ($request->hasFile('file')) {
          $file = $request->file('file');
          $filename = FileService::safeUploadName($file, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png']);
          $file->storeAs('document-template', $filename, 'public');
          $data['file_name'] = $filename;
      }
      $data['created_by'] = Auth::id();
      documentTemplate::create($data);
      Alert::success("Success", 'Document Eksternal Type added successfully.');
      return redirect()->route('document-template.index');
    } catch (Exception $e) {
      $message = $e->getMessage();
      Alert::error("error", $message);
      return back()->withInput();
    }
  }

  public function edit(documentTemplate $documentTemplate)
  {
    return view('content.document-template.edit', compact('documentTemplate'));
  }

  public function show(documentTemplate $documentTemplate)
  {
    return view('content.document-template.view', compact('documentTemplate'));
  }

  public function update(documentTemplate $documentTemplate, Request $request)
  {
    try {
      $request->validate([
        'file' => 'nullable|file|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png|max:20480',
      ]);
      $data = $request->except(['file']);
      if ($request->hasFile('file')) {
          if ($documentTemplate->file_name) {
            FileService::delete('document-template', $documentTemplate->file_name);
          }
          $file = $request->file('file');
          $filename = FileService::safeUploadName($file, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png']);
          $file->storeAs('document-template', $filename, 'public');
          $documentTemplate->file_name = $filename;
          $data['file_name'] = $filename;
      }
      $data['updated_by'] = Auth::id();
      $documentTemplate->update($data);
      Alert::success("Success", 'Document Template updated successfully.');
    } catch (Exception $e) {
      $message = $e->getMessage();
      Alert::error("error", $message);
    }
    return redirect()->route('document-template.index');
  }

  public function destroy(DocumentTemplate $documentTemplate)
  {
    try {
          if ($documentTemplate->file_name) {
            FileService::delete('document-template', $documentTemplate->file_name);
          }
          $documentTemplate->delete();
          Alert::success("Success", 'Document Template deleted successfully.');
    } catch (Exception $e) {
        $message = $e->getMessage();
        Alert::error("error", $message);
    }
    return redirect()->route('document-template.index');
  }

  public function download($id)
  {
      $doc = DocumentTemplate::findOrFail($id);
      $file = FileService::safePublicPath('document-template', $doc->file_name);
      if (!$file) {
          abort(404, 'File tidak ditemukan.');
      }

      return response()->download($file, basename($doc->file_name));
  }

}
