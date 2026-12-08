<?php
/* =============================================================================
   Controller — base class of every API controller (app/bll/controllers).
   -----------------------------------------------------------------------------
   A controller is the entry point of the Business Logic Layer for one
   resource. Its job is small: check who is calling (role), read the input,
   call a Service (business rules) and send the answer. It never runs SQL.

   Example of a controller:
       class ProductsController extends Controller
       {
           public function routes(): array
           {
               return [
                   ['GET',  '', 'list'],
                   ['POST', '', 'create'],
               ];
           }
           public function list(array $params): void
           {
               $user = $this->requireRole('client');
               $this->ok((new ProductService())->listFor($user['user_id']));
           }
       }
   ============================================================================= */
abstract class Controller
{
    /** @return array<int, array{0:string,1:string,2:string}> [method, pattern, action] */
    abstract public function routes(): array;

    /** The logged-in user (throws 401 if nobody is logged in). */
    protected function user(): array
    {
        return Auth::requireLogin();
    }

    /** The logged-in user if they have one of $roles (401 / 403 otherwise). */
    protected function requireRole(string ...$roles): array
    {
        return Auth::requireRole(...$roles);
    }

    protected function body(): array
    {
        return Request::body();
    }

    protected function ok($data = ['ok' => true]): void
    {
        Response::json($data, 200);
    }

    protected function created($data): void
    {
        Response::json($data, 201);
    }
}
